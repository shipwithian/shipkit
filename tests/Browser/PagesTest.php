<?php

use App\Models\InviteLink;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Password;

/**
 * Every page in resources/js/pages with how to reach it: who is signed in, if anyone, and the URL.
 *
 * @return array<string, Closure(): string>
 */
function browserPages(): array
{
    $as = function (User $user, string $url): string {
        test()->actingAs($user);

        return $url;
    };

    return [
        'welcome' => fn (): string => route('home'),
        'dashboard' => fn (): string => $as(User::factory()->create(), route('dashboard')),
        'errors/show' => fn (): string => url('/no-such-page'),
        'auth/login' => fn (): string => route('login'),
        'auth/register' => fn (): string => route('register'),
        'auth/forgot-password' => fn (): string => route('password.request'),
        'auth/reset-password' => function (): string {
            $user = User::factory()->create();

            return route('password.reset', ['token' => Password::createToken($user), 'email' => $user->email]);
        },
        'auth/verify-email' => fn (): string => $as(User::factory()->unverified()->create(), route('verification.notice')),
        'auth/confirm-password' => fn (): string => $as(User::factory()->create(), route('password.confirm')),
        'auth/two-factor-challenge' => function (): string {
            test()->withSession(['login.id' => User::factory()->withTwoFactor()->create()->getKey()]);

            return route('two-factor.login');
        },
        'auth/oauth-authorize' => fn (): string => $as(User::factory()->create(), url('/oauth/authorize?'.http_build_query([
            'client_id' => (string) oauthApp()->getKey(),
            'redirect_uri' => 'https://partner.test/callback',
            'response_type' => 'code',
            'scope' => 'api',
            'state' => 'state-123',
            'code_challenge' => strtr(rtrim(base64_encode(hash('sha256', 'verifier', true)), '='), '+/', '-_'),
            'code_challenge_method' => 'S256',
        ]))),
        'auth/accept-invite' => fn (): string => route('invites.show', InviteLink::factory()->create()->token),
        'auth/invite-unavailable' => fn (): string => route('invites.show', 'unknown-token'),
        'permissions/index' => fn (): string => $as(protectedUser(), route('permissions.index')),
        'roles/index' => fn (): string => $as(protectedUser(), route('roles.index')),
        'roles/permissions' => fn (): string => $as(protectedUser(), route('roles.permissions.edit', Role::create(['name' => 'editor', 'guard_name' => 'web']))),
        'users/index' => fn (): string => $as(protectedUser(), route('users.index')),
        'settings/profile' => fn (): string => $as(User::factory()->create(), route('profile.edit')),
        'settings/security' => function () use ($as): string {
            test()->withSession(['auth.password_confirmed_at' => time()]);

            return $as(User::factory()->create(), route('security.edit'));
        },
        'settings/appearance' => fn (): string => $as(User::factory()->create(), route('appearance.edit')),
        'settings/ai-assistants' => fn (): string => $as(User::factory()->create(), route('ai-assistants.edit')),
    ];
}

it('lists every page, so a new page is opened in a browser too', function () {
    $pages = collect(File::allFiles(resource_path('js/pages')))
        ->map(fn (SplFileInfo $file): string => str_replace('.tsx', '', $file->getRelativePathname()))
        ->reject(fn (string $page): bool => str_contains($page, '/partials/'))
        ->sort()
        ->values()
        ->all();

    expect(collect(browserPages())->keys()->sort()->values()->all())->toBe($pages);
});

it('opens without script errors, accessibility problems, or sideways scrolling', function (string $component, string $theme) {
    $url = browserPages()[$component]();
    $page = visit($url)->on()->mobile();
    $page = $theme === 'dark' ? $page->inDarkMode() : $page->inLightMode();

    $page->assertScript('JSON.parse(document.querySelector("script[data-page]").textContent).component', $component)
        ->assertPresent('#app > *')
        ->assertNoSmoke()
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        ->assertNoAccessibilityIssues();
})->with(array_keys(browserPages()))->with(['light', 'dark']);

it('lets keyboard users jump past the navigation', function () {
    $this->actingAs(User::factory()->create());

    visit(route('dashboard'))
        ->keys('css=body', 'Tab')
        ->assertPresent('a[href="#main-content"]:focus')
        ->keys('a[href="#main-content"]', 'Enter')
        ->assertPresent('#main-content:focus');
});
