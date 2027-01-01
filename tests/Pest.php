<?php

use App\Console\Commands\ShipCommand;
use App\Enums\ApiScope;
use App\Enums\SystemPermission;
use App\Enums\SystemRole;
use App\Models\OAuthClient;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\Flags\Flags;
use App\Support\Review\UsageLimits;
use Database\Seeders\AccessControlSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\QueryException;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Process\FakeProcessResult;
use Illuminate\Process\FakeProcessSequence;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Illuminate\Testing\Fluent\AssertableJson;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Laravel\Passport\Token;
use Pest\Browser\Api\AwaitableWebpage;
use Pest\Browser\Api\PendingAwaitablePage;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\Mime\Email;
use Symfony\Component\Process\ExecutableFinder;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

/**
 * The folders `scratchDirectory()` made in the running test.
 */
final class ScratchDirectories
{
    /**
     * @var list<string>
     */
    public static array $created = [];
}

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        // CI's flags-on job runs the suite again with SHIPKIT_FLAGS=on, so the work behind every
        // flag in app/Flags is tested switched on as well as off.
        if (getenv('SHIPKIT_FLAGS') === 'on') {
            app(Flags::class)->switchAllOn();
        }
    })
    ->in('Feature', 'Browser');

// Browser tests drive the built frontend in Chromium through Playwright. `composer test:browser`
// builds the assets and runs them. phpunit.xml leaves the suite out of defaultTestSuite, because
// loading one of these files starts Playwright, which a run without Node packages does not have.
pest()
    ->beforeEach(function () {
        $this->withVite();

        // The built assets, even while a dev server runs or left `public/hot` behind: a page whose
        // scripts come from a server that is gone stays blank, and a blank page has no errors.
        Vite::useHotFile(storage_path('framework/testing/vite.hot'));
    })
    ->in('Browser');

// A static, not the File facade: some of these tests run without the application.
pest()->afterEach(fn () => deleteScratchDirectories())->in('ShipKit');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Protected records are created only by ShipKit's access-control bootstrap, so tests get them by
 * running the same seeder the application runs.
 */
function seedProtectedRecords(): void
{
    if (! Role::query()->where('name', SystemRole::SuperAdmin->value)->exists()) {
        test()->seed(AccessControlSeeder::class);
    }
}

function protectedRole(): Role
{
    seedProtectedRecords();

    return Role::query()->where('name', SystemRole::SuperAdmin->value)->firstOrFail();
}

function protectedPermission(): Permission
{
    seedProtectedRecords();

    return Permission::query()->where('name', SystemPermission::ManageRolesResource->value)->firstOrFail();
}

function protectedUser(): User
{
    return protectedRole()->users()->firstOrFail();
}

/**
 * The only email sent so far, as its recipient's mail app receives it.
 */
function sentEmail(): Email
{
    $transport = Mail::mailer()->getSymfonyTransport();
    assert($transport instanceof ArrayTransport);

    $email = $transport->messages()->sole()->getOriginalMessage();
    assert($email instanceof Email);

    return $email;
}

/**
 * Spy on the log, run the write, and assert it logged the change once with the web channel.
 */
function expectWebChannelLog(string $change, Closure $write): void
{
    Log::spy();

    $write();

    Log::shouldHaveReceived('info')
        ->withArgs(fn (string $message, array $context): bool => $message === "{$change} via Web."
            && ($context['channel']['kind'] ?? null) === 'web')
        ->once();
}

/**
 * @param  array<int, string>  $permissions
 */
function userWithPermissions(array $permissions): User
{
    if (array_intersect($permissions, array_column(SystemPermission::cases(), 'value')) !== []) {
        seedProtectedRecords();
    }

    $role = Role::create([
        'name' => 'test-role-'.Str::uuid(),
        'guard_name' => 'web',
    ]);

    $role->givePermissionTo(
        collect($permissions)->map(
            fn (string $permission): Permission => Permission::findOrCreate($permission, 'web'),
        ),
    );

    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

/**
 * Authenticate the next API requests as the user, with a token carrying the `api` scope.
 *
 * @return TestCase
 */
function actingAsApi(User $user): object
{
    Passport::actingAs($user, [ApiScope::Api->value]);

    return test();
}

/**
 * An app that signs users in through the authorization-code flow, created the way `passport:client --public` creates one.
 */
function oauthApp(string $name = 'Partner App'): OAuthClient
{
    /** @var OAuthClient */
    return app(ClientRepository::class)->createAuthorizationCodeGrantClient($name, ['https://partner.test/callback'], confidential: false);
}

/**
 * An access token, with its refresh token, that the user granted an app through the consent screen.
 */
function connectedAppToken(User $user, ?OAuthClient $app = null): Token
{
    $app ??= oauthApp();

    /** @var Token $token */
    $token = Passport::token()->newQuery()->forceCreate([
        'id' => Str::random(80),
        'user_id' => $user->getKey(),
        'client_id' => $app->getKey(),
        'scopes' => [ApiScope::Api->value],
        'revoked' => false,
        'expires_at' => now()->addHour(),
    ]);

    Passport::refreshToken()->newQuery()->forceCreate([
        'id' => Str::random(80),
        'access_token_id' => $token->getKey(),
        'revoked' => false,
        'expires_at' => now()->addDays(30),
    ]);

    return $token;
}

/**
 * Tokens an app receives the real way: the user signs in, approves on the consent screen, and the
 * app exchanges the code with its PKCE verifier.
 *
 * @return array{access_token: string, refresh_token: string}
 */
function tokensThroughConsent(User $user, OAuthClient $app, string $scope, string $redirectUri = 'https://partner.test/callback'): array
{
    $verifier = Str::random(64);
    $authToken = null;

    test()->actingAs($user)
        ->get('/oauth/authorize?'.http_build_query([
            'client_id' => (string) $app->getKey(),
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => $scope,
            'state' => 'state-123',
            'code_challenge' => strtr(rtrim(base64_encode(hash('sha256', $verifier, true)), '='), '+/', '-_'),
            'code_challenge_method' => 'S256',
        ]))
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use (&$authToken): void {
            $authToken = $page->toArray()['props']['authToken'];
        });

    $location = (string) test()->post('/oauth/authorize', [
        'state' => 'state-123',
        'client_id' => (string) $app->getKey(),
        'auth_token' => $authToken,
    ])->headers->get('Location');

    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    Auth::forgetGuards();

    /** @var array{access_token: string, refresh_token: string} */
    return test()->postJson('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => (string) $app->getKey(),
        'redirect_uri' => $redirectUri,
        'code_verifier' => $verifier,
        'code' => $query['code'] ?? '',
    ])->assertOk()->json();
}

/**
 * An access token for an AI client the user connected, carrying only `mcp:use`.
 */
function connectedAppAccessToken(User $user, OAuthClient $app): string
{
    return tokensThroughConsent($user, $app, ApiScope::McpUse->value)['access_token'];
}

/**
 * Every page in resources/js/pages with how to reach it: who is signed in, if anyone, and the URL.
 * Each feature lists its own in tests/Browser/pages/{feature}.php, so that features built side by
 * side do not edit the same list. A key is the page's component, and `{component}:{view}` for a
 * second way to see it, such as `roles/index:reader`.
 *
 * @return array<string, Closure(): string>
 */
function browserPages(): array
{
    return array_merge(...array_map(fn (string $file): array => require $file, browserPageFiles()));
}

/**
 * @return list<string>
 */
function browserPageFiles(): array
{
    return glob(__DIR__.'/Browser/pages/*.php') ?: [];
}

/**
 * Sign in, and give the URL of the page to open: as a user holding every permission, so the browser
 * sees every control, or as the given user, for a view with less.
 */
function pageAs(string $url, ?User $user = null): string
{
    test()->actingAs($user ?? userWithEveryPermission());

    return $url;
}

/**
 * A new user holding every permission the seeders create, seeded as `db:seed` sets up production.
 *
 * @param  Factory<User>|null  $factory
 */
function userWithEveryPermission(?Factory $factory = null): User
{
    test()->seed(DatabaseSeeder::class);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $user = ($factory ?? User::factory())->create();
    $user->givePermissionTo(Permission::query()->get());

    return $user;
}

/**
 * Wait until a dialog has finished fading in or out. Contrast measured while it fades in is not the
 * contrast people read.
 */
function waitForAnimations(AwaitableWebpage|PendingAwaitablePage $page): void
{
    $page->script('Promise.all(document.getAnimations().map((animation) => animation.finished)).then(() => true)');
}

/**
 * Send one JSON-RPC message to /mcp, with a bearer token when given.
 *
 * @param  array<string, mixed>  $params
 */
function mcpRequest(?string $token, string $method, array $params = []): TestResponse
{
    $request = $token === null ? test() : test()->withToken($token);

    return $request->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params]);
}

/**
 * The confirmation_token a consequential tool returned for its summary.
 */
function confirmationTokenFrom(Laravel\Mcp\Server\Testing\TestResponse $response): string
{
    $token = null;

    $response->assertOk()->assertStructuredContent(function (AssertableJson $content) use (&$token): void {
        $token = $content->toArray()['confirmation_token'];
        $content->etc();
    });

    return (string) $token;
}

const REVIEW_BASE = '1111111aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

const REVIEW_END = '4a3821c0d5e1f2a3b4c5d6e7f8091a2b3c4d5e6f';

const SHIP_BASE = '1111111aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

const SHIP_END = '4a3821c0d5e1f2a3b4c5d6e7f8091a2b3c4d5e6f';

const TRUNK_RULES_LOOKUP = "gh api repos/acme/cafe/rules/branches/main --jq '[.[].type] | join(\",\")'";

const TRUNK_RULESET_ID_LOOKUP = "gh api --paginate repos/acme/cafe/rulesets --jq '.[] | select(.name == \"main (trunk)\") | .id'";

const TRUNK_RULESET_CREATE = 'gh api repos/acme/cafe/rulesets --method POST --input - --silent';

/**
 * Pretend the given programs are installed on PATH.
 *
 * @param  list<string>  $installed
 */
function programsInstalled(array $installed): void
{
    app()->instance(ExecutableFinder::class, new class($installed) extends ExecutableFinder
    {
        /**
         * @param  list<string>  $installed
         */
        public function __construct(private array $installed) {}

        public function find(string $name, ?string $default = null, array $extraDirs = []): ?string
        {
            return in_array($name, $this->installed, true) ? "/usr/local/bin/{$name}" : $default;
        }
    });
}

/**
 * Pretend every program is installed on PATH except the ones named.
 */
function shipWithout(string ...$missing): void
{
    app()->instance(ExecutableFinder::class, new class($missing) extends ExecutableFinder
    {
        /**
         * @param  list<string>  $missing
         */
        public function __construct(private array $missing) {}

        public function find(string $name, ?string $default = null, array $extraDirs = []): ?string
        {
            return in_array($name, $this->missing, true) ? $default : "/usr/local/bin/{$name}";
        }
    });
}

/**
 * Pretend `gh`, `claude`, and `codex` are installed or not.
 */
function ghInstalled(bool $installed, bool $claude = true, bool $codex = true): void
{
    programsInstalled(array_keys(array_filter(['gh' => $installed, 'claude' => $claude, 'codex' => $codex])));
}

/**
 * What the Claude reviewer session prints with --output-format json and a --json-schema.
 *
 * @param  list<array{severity: string, summary: string}>  $findings
 */
function reviewerFinds(array $findings, string $report = "## Standards\n\nThe review."): FakeProcessResult
{
    return Process::result((string) json_encode([
        'type' => 'result',
        'is_error' => false,
        'result' => 'Done.',
        'structured_output' => ['findings' => $findings, 'report' => $report],
    ]));
}

/**
 * The absolute path of the folder a review wrote its material to, read from the reviewer's prompt.
 */
function reviewMaterialDirectory(string $prompt): string
{
    preg_match('#storage/framework/cache/shipkit-review/[^/\s]+#', $prompt, $match);

    return base_path($match[0] ?? throw new RuntimeException('The prompt names no review material.'));
}

/**
 * Fake JSON returned by `gh issue view <n> --json title,body,comments`.
 *
 * @param  list<array{author: array{login: string}, body: string}>  $comments
 */
function fakeIssueSpec(string $title, string $body = '', array $comments = []): FakeProcessResult
{
    return Process::result((string) json_encode([
        'title' => $title,
        'body' => $body,
        'comments' => $comments,
    ]));
}

/**
 * Fake `gh issue create` or `gh pr comment` while capturing the markdown written to `--body-file`.
 */
function captureIssueBody(?string &$body, string $url = "https://github.com/acme/cafe/issues/90\n"): Closure
{
    return function ($process) use (&$body, $url): FakeProcessResult {
        if (preg_match("/--body-file '([^']+)'/", $process->command, $match)) {
            $body = (string) file_get_contents($match[1]);
        }

        return Process::result($url);
    };
}

/**
 * Fake two unpushed commits on the trunk `main`, whose messages refer to spec #41, reviewed by a
 * session that finds the given findings.
 *
 * @param  list<array{severity: string, summary: string}>  $findings
 * @param  array<string, FakeProcessResult|Closure>  $overrides
 */
function fakeReview(array $findings = [], array $overrides = []): void
{
    forgetUsageLimits();
    $range = REVIEW_BASE.'..'.REVIEW_END;

    Process::fake([
        'git rev-parse --path-format=absolute --git-common-dir' => Process::result(shipGitDirectory()."\n"),
        "git fetch --quiet origin 'main'" => Process::result(),
        "git rev-parse --verify 'origin/main^{commit}'" => Process::result(REVIEW_BASE."\n"),
        "git rev-parse --verify 'HEAD^{commit}'" => Process::result(REVIEW_END."\n"),
        "git rev-list --count {$range}" => Process::result("2\n"),
        'git merge-base --is-ancestor '.REVIEW_BASE.' '.REVIEW_END => Process::result(),
        "git log --format=%B {$range}" => Process::result("Add the order total\n\nRefs #41\n"),
        'git diff '.REVIEW_BASE.' '.REVIEW_END => Process::result("diff --git a/app/Models/Order.php b/app/Models/Order.php\n+// a change\n"),
        "git log --format='%h %s%n%n%b' {$range}" => Process::result("4a3821c Add the order total\n\nRefs #41\n"),
        'git diff --name-only '.REVIEW_BASE.' '.REVIEW_END => Process::result("app/Models/Order.php\n"),
        "gh issue view '41' --json title,body,comments" => fakeIssueSpec('the spec', 'Implement the order total.'),
        'claude -p *' => reviewerFinds($findings),
        'git remote get-url origin' => Process::result("git@github.com:acme/cafe.git\n"),
        'gh api repos/acme/cafe/commits/'.REVIEW_END.' --jq .author.login' => Process::result("alice\n"),
        'gh issue create *' => Process::result("https://github.com/acme/cafe/issues/90\n"),
        'gh api repos/acme/cafe/statuses/*' => Process::result(),
        ...$overrides,
    ]);
}

/**
 * Forget the usage limits an earlier test of this process recorded.
 */
function forgetUsageLimits(): void
{
    File::delete(File::glob(shipGitDirectory().'/'.UsageLimits::FILE.'*'));
}

/**
 * A scratch folder of this test's own, deleted after it. The system temp folder is shared with every
 * other process on the machine, so a test never deletes there by pattern: that removes the fixtures
 * of a suite running in another worktree.
 */
function scratchDirectory(string $name): string
{
    $directory = sys_get_temp_dir()."/shipkit-{$name}-".Str::uuid();
    (new Filesystem)->ensureDirectoryExists($directory);
    ScratchDirectories::$created[] = $directory;

    return $directory;
}

/**
 * Delete the folders `scratchDirectory()` made for this test.
 */
function deleteScratchDirectories(): void
{
    foreach (ScratchDirectories::$created as $directory) {
        (new Filesystem)->deleteDirectory($directory);
    }

    ScratchDirectories::$created = [];
}

/**
 * A git directory for the ship lock, one per test process, so parallel tests never wait on each other.
 */
function shipGitDirectory(): string
{
    $directory = sys_get_temp_dir().'/shipkit-ship-'.getmypid();
    File::ensureDirectoryExists($directory);

    return $directory;
}

/**
 * Fake a clean checkout of the trunk `main` with two commits to ship, every check green, a push
 * GitHub accepts, and a review that finds nothing. Override any call.
 *
 * @param  array<string, FakeProcessResult|FakeProcessSequence>  $overrides
 */
function fakeShip(array $overrides = []): void
{
    forgetUsageLimits();
    $range = SHIP_BASE.'..'.SHIP_END;

    Process::fake([
        'git rev-parse --path-format=absolute --git-common-dir' => Process::result(shipGitDirectory()."\n"),
        'git rev-parse --abbrev-ref HEAD' => Process::result("main\n"),
        'git rev-parse --path-format=absolute --git-path rebase-merge --git-path rebase-apply' => Process::result(),
        'git status --porcelain --untracked-files=all' => Process::result(),
        "git fetch --quiet origin 'main'" => Process::result(),
        "git rebase --quiet 'origin/main'" => Process::result(),
        "git rev-list --count 'origin/main..HEAD'" => Process::result("2\n"),
        "git log --reverse --format=%at 'origin/main..HEAD'" => Process::result((now()->getTimestamp() - 2 * 3600)."\n".(now()->getTimestamp() - 600)."\n"),
        "git diff --numstat 'origin/main..HEAD'" => Process::result("12\t3\tapp/Models/Order.php\n40\t0\ttests/Feature/Orders/OrderTotalTest.php\n"),
        "git diff --name-only --diff-filter=AM 'origin/main..HEAD' -- database/migrations" => Process::result(),
        'git diff --name-only '.SHIP_END.' HEAD -- composer.lock package-lock.json' => Process::result(),
        'composer ci:check' => Process::result('All checks passed.'),
        "git diff --name-only 'origin/main..HEAD' -- ".implode(' ', ShipCommand::FRONTEND) => Process::result(),
        "git show 'origin/main:.ai/rules/enforcement.md'" => Process::result("| Rule | Check |\n| --- | --- |\n| Layers stay apart | `ArchitectureTest` |\n"),
        "git ls-tree -r --name-only 'origin/main'" => Process::result("tests/ArchitectureTest.php\napp/Models/Order.php\n"),
        "git show 'origin/main:tests/ArchitectureTest.php'" => Process::result("<?php\n\nit('keeps layers apart', fn () => true);\n"),
        "git show 'HEAD:tests/ArchitectureTest.php'" => Process::result("<?php\n\nit('keeps layers apart', fn () => true);\n"),
        "git diff --find-renames --name-status 'origin/main' 'HEAD'" => Process::result(''),
        "git rev-parse 'origin/main'" => Process::result(SHIP_BASE."\n"),
        "git push --quiet origin 'HEAD:main'" => Process::result(),
        'git rev-parse HEAD' => Process::result(SHIP_END."\n"),
        "git rev-parse --verify '".SHIP_BASE."^{commit}'" => Process::result(SHIP_BASE."\n"),
        "git rev-parse --verify '".SHIP_END."^{commit}'" => Process::result(SHIP_END."\n"),
        "git rev-list --count {$range}" => Process::result("2\n"),
        'git merge-base --is-ancestor '.SHIP_BASE.' '.SHIP_END => Process::result(),
        "git log --format=%B {$range}" => Process::result("Add the order total\n"),
        'git diff '.SHIP_BASE.' '.SHIP_END => Process::result("diff --git a/app/Models/Order.php b/app/Models/Order.php\n"),
        "git log --format='%h %s%n%n%b' {$range}" => Process::result("4a3821c Add the order total\n"),
        'git diff --name-only '.SHIP_BASE.' '.SHIP_END => Process::result("app/Models/Order.php\n"),
        'claude -p *' => Process::result((string) json_encode(['structured_output' => ['findings' => [], 'report' => 'Consistent with the rules.']])),
        'git remote get-url origin' => Process::result("git@github.com:acme/cafe.git\n"),
        'gh auth status' => Process::result(),
        'gh run list *' => Process::result('[{"conclusion":"success","url":"https://github.com/acme/cafe/actions/runs/7"}]'),
        'gh api repos/acme/cafe/commits/'.SHIP_END.' --jq .author.login' => Process::result("alice\n"),
        'gh api repos/acme/cafe/statuses/*' => Process::result(),
        'git rebase --abort' => Process::result(),
        'git worktree list --porcelain' => Process::result(),
        ...$overrides,
    ]);
}

/**
 * Fake the git and gh calls of a project on GitHub that is set up for the trunk `main`.
 *
 * @param  array<string, FakeProcessResult>  $overrides
 */
function fakeGitHub(array $overrides = []): void
{
    Process::fake([
        'git remote get-url origin' => Process::result("git@github.com:acme/cafe.git\n"),
        'gh auth status' => Process::result(),
        'gh api repos/acme/cafe --jq .default_branch' => Process::result("main\n"),
        'gh api repos/acme/cafe/branches/main --jq .name' => Process::result("main\n"),
        TRUNK_RULES_LOOKUP => Process::result("deletion,non_fast_forward\n"),
        'gh api repos/acme/cafe/labels/review --jq .name' => Process::result("review\n"),
        'gh api repos/acme/cafe/branches/staging --jq .name' => Process::result('', 'gh: Branch not found (HTTP 404)', 1),
        'gh issue list *' => Process::result("[]\n"),
        'git rev-parse --verify *' => Process::result('', '', 1),
        "gh secret list --repo 'acme/cafe' --json name --jq '.[].name'" => Process::result("LARAVEL_CLOUD_DEPLOY_HOOK\n"),
        ...$overrides,
    ]);
}

/**
 * Point the application at a scratch project whose boost.json lists the given agents.
 *
 * @param  list<string>  $boostAgents
 */
function doctorInScratchProject(array $boostAgents): string
{
    $basePath = sys_get_temp_dir().'/shipkit-doctor-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($basePath);
    File::put("{$basePath}/boost.json", (string) json_encode(['agents' => $boostAgents]));
    app()->setBasePath($basePath);

    return $basePath;
}

/**
 * Run the callback with the given connection as the default, so models and the transaction that
 * `GuardsInvariants` opens both use it.
 *
 * @template TResult
 *
 * @param  Closure(): TResult  $callback
 * @return TResult
 */
function onConnection(string $connection, Closure $callback): mixed
{
    $default = DB::getDefaultConnection();
    DB::setDefaultConnection($connection);

    try {
        return $callback();
    } finally {
        DB::setDefaultConnection($default);
    }
}

/**
 * Assert the write waited on another transaction's lock until the lock timeout cancelled it, and
 * that it waited while reading what it counts, not later while saving.
 */
function expectLockTimeout(Closure $write): void
{
    try {
        $write();
    } catch (QueryException $exception) {
        expect($exception->getCode())->toBe('55P03', $exception->getMessage());
        expect($exception->getSql())->toEndWith('for update', 'The write waited only once it was saving, after it had already read what it counts, so it needs lockForUpdate() on that read.');

        return;
    }

    test()->fail('The second write ran without waiting for the first one to commit, so both could pass the guard.');
}
