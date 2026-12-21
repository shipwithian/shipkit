<?php

use App\Mcp\Servers\PublicServer;
use App\Mcp\Tools\AppInfo\ShowAppInfoTool;
use App\Models\User;
use App\Support\AppDomains;
use Illuminate\Http\Request;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Load routes/web.php into a fresh collection under the current config, run the assertions, and
 * put the app's own routes back.
 */
function withFreshWebRoutes(Closure $assertions): void
{
    $originalRoutes = Route::getRoutes();
    $routes = new RouteCollection;
    Route::setRoutes($routes);

    try {
        require base_path('routes/web.php');
        $routes->refreshNameLookups();

        $assertions($routes);
    } finally {
        Route::setRoutes($originalRoutes);
    }
}

it('serves everything from one host when the domains are unset or the same', function () {
    config(['app.public_domain' => null, 'app.app_domain' => null]);

    expect(AppDomains::isSplit())->toBeFalse()
        ->and(AppDomains::publicDomain())->toBeNull()
        ->and(AppDomains::appDomain())->toBeNull()
        ->and(AppDomains::publicUrl('/mcp/public'))->toBe(url('/mcp/public'))
        ->and(AppDomains::appUrl('/mcp'))->toBe(url('/mcp'));

    config(['app.public_domain' => 'example.com', 'app.app_domain' => 'example.com']);

    expect(AppDomains::isSplit())->toBeFalse()
        ->and(AppDomains::appDomain())->toBeNull();
});

it('builds split-domain urls with APP_URL\'s scheme and port', function () {
    config([
        'app.url' => 'https://example.com',
        'app.public_domain' => 'example.com',
        'app.app_domain' => 'app.example.com',
    ]);

    expect(AppDomains::isSplit())->toBeTrue()
        ->and(AppDomains::publicUrl())->toBe('https://example.com')
        ->and(AppDomains::publicUrl('/mcp/public'))->toBe('https://example.com/mcp/public')
        ->and(AppDomains::appUrl('/mcp'))->toBe('https://app.example.com/mcp');

    config([
        'app.url' => 'http://localhost:8000',
        'app.public_domain' => 'localhost',
        'app.app_domain' => 'app.localhost',
    ]);

    expect(AppDomains::appUrl('/mcp'))->toBe('http://app.localhost:8000/mcp')
        ->and(AppDomains::publicUrl('/mcp/public'))->toBe('http://localhost:8000/mcp/public');
});

it('registers passkeys for the app domain when split, and for APP_URL\'s host when not', function () {
    $relyingPartyId = fn (): string => (require config_path('fortify.php'))['passkeys']['relying_party_id'];
    config(['app.url' => 'http://localhost:8000']);

    config(['app.public_domain' => null, 'app.app_domain' => null]);
    expect($relyingPartyId())->toBe('localhost');

    config(['app.public_domain' => 'localhost', 'app.app_domain' => 'app.localhost']);
    expect($relyingPartyId())->toBe('app.localhost');
});

it('advertises the app domain\'s MCP url to AI clients and on the AI assistants page', function () {
    config([
        'app.url' => 'https://example.com',
        'app.public_domain' => 'example.com',
        'app.app_domain' => 'app.example.com',
    ]);

    PublicServer::tool(ShowAppInfoTool::class)
        ->assertOk()
        ->assertSee('https://app.example.com/mcp');

    $this->actingAs(User::factory()->create())
        ->get(route('ai-assistants.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('mcpUrl', 'https://app.example.com/mcp')
            ->where('publicMcpUrl', 'https://example.com/mcp/public'));
});

it('answers each page only on its own domain when split', function () {
    config([
        'app.url' => 'https://example.com',
        'app.public_domain' => 'example.com',
        'app.app_domain' => 'app.example.com',
    ]);

    withFreshWebRoutes(function (RouteCollection $routes): void {
        expect($routes->match(Request::create('https://example.com/', 'GET'))->getName())->toBe('home')
            ->and($routes->match(Request::create('https://app.example.com/', 'GET'))->getName())->toBe('app.home')
            ->and($routes->match(Request::create('https://app.example.com/dashboard', 'GET'))->getName())->toBe('dashboard')
            ->and($routes->match(Request::create('https://app.example.com/settings/profile', 'GET'))->getName())->toBe('profile.edit');

        expect(fn () => $routes->match(Request::create('https://example.com/dashboard', 'GET')))
            ->toThrow(NotFoundHttpException::class)
            ->and(fn () => $routes->match(Request::create('https://other.example.com/', 'GET')))
            ->toThrow(NotFoundHttpException::class);
    });
});

it('answers every page on any host when not split', function () {
    config(['app.public_domain' => null, 'app.app_domain' => null]);

    withFreshWebRoutes(function (RouteCollection $routes): void {
        expect($routes->match(Request::create('https://anything.test/', 'GET'))->getName())->toBe('home')
            ->and($routes->match(Request::create('https://anything.test/dashboard', 'GET'))->getName())->toBe('dashboard')
            ->and($routes->getByName('app.home'))->toBeNull();
    });
});

it('turns a cross-origin GET visit into a full-page navigation and leaves other visits alone', function () {
    $script = <<<'JS'
        import { pathToFileURL } from 'node:url';

        const { resolveInertiaBeforeVisit } = await import(pathToFileURL(process.argv[1]).href);
        const visit = (url, method = 'get', prefetch = false) => ({ url: new URL(url), method, prefetch });
        const publicSite = { origin: 'https://example.com', port: '' };
        const localDev = { origin: 'http://localhost:8000', port: '8000' };

        process.stdout.write(JSON.stringify({
            sameOrigin: resolveInertiaBeforeVisit(visit('https://example.com/'), publicSite),
            localhostKeepsPort: resolveInertiaBeforeVisit(visit('http://localhost/'), localDev),
            crossOrigin: resolveInertiaBeforeVisit(visit('https://app.example.com/dashboard'), publicSite),
            crossOriginLocalhost: resolveInertiaBeforeVisit(visit('http://app.localhost/dashboard'), localDev),
            crossOriginPrefetch: resolveInertiaBeforeVisit(visit('https://app.example.com/dashboard', 'get', true), publicSite),
            crossOriginPost: resolveInertiaBeforeVisit(visit('https://app.example.com/logout', 'post'), publicSite),
        }));
    JS;

    $result = Process::run(['node', '--experimental-strip-types', '--input-type=module', '-e', $script, base_path('resources/js/lib/cross-origin-visit.ts')]);

    expect($result->successful())->toBeTrue($result->errorOutput());

    expect(json_decode($result->output(), true, 512, JSON_THROW_ON_ERROR))->toBe([
        'sameOrigin' => ['type' => 'allow'],
        'localhostKeepsPort' => ['type' => 'allow'],
        'crossOrigin' => ['type' => 'navigate', 'url' => 'https://app.example.com/dashboard'],
        'crossOriginLocalhost' => ['type' => 'navigate', 'url' => 'http://app.localhost:8000/dashboard'],
        'crossOriginPrefetch' => ['type' => 'cancel'],
        'crossOriginPost' => ['type' => 'allow'],
    ]);
});

it('gives only a portless *.localhost url the dev server\'s port', function () {
    $script = <<<'JS'
        import { pathToFileURL } from 'node:url';

        const { keepLocalDevPort } = await import(pathToFileURL(process.argv[1]).href);
        const check = (href, port) => {
            const url = new URL(href);
            const changed = keepLocalDevPort(url, port);

            return { changed, url: url.toString() };
        };

        process.stdout.write(JSON.stringify({
            localhost: check('http://localhost/', '8000'),
            subdomain: check('http://app.localhost/dashboard', '8000'),
            hasPort: check('http://app.localhost:9000/', '8000'),
            otherHost: check('https://app.example.com/', '8000'),
            noDevPort: check('http://app.localhost/', ''),
        }));
    JS;

    $result = Process::run(['node', '--experimental-strip-types', '--input-type=module', '-e', $script, base_path('resources/js/lib/cross-origin-visit.ts')]);

    expect($result->successful())->toBeTrue($result->errorOutput());

    expect(json_decode($result->output(), true, 512, JSON_THROW_ON_ERROR))->toBe([
        'localhost' => ['changed' => true, 'url' => 'http://localhost:8000/'],
        'subdomain' => ['changed' => true, 'url' => 'http://app.localhost:8000/dashboard'],
        'hasPort' => ['changed' => false, 'url' => 'http://app.localhost:9000/'],
        'otherHost' => ['changed' => false, 'url' => 'https://app.example.com/'],
        'noDevPort' => ['changed' => false, 'url' => 'http://app.localhost/'],
    ]);
});
