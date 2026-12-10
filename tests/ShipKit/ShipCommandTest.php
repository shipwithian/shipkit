<?php

use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Process\FakeProcessResult;
use Illuminate\Process\FakeProcessSequence;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\ExecutableFinder;

uses(TestCase::class);

const SHIP_BASE = '1111111aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

const SHIP_END = '4a3821c0d5e1f2a3b4c5d6e7f8091a2b3c4d5e6f';

/**
 * Fake a clean checkout of the trunk `main` with two commits to ship, every check green, a push
 * GitHub accepts, and a review that finds nothing. Override any call.
 *
 * @param  array<string, FakeProcessResult|FakeProcessSequence>  $overrides
 */
function fakeShip(array $overrides = []): void
{
    $range = SHIP_BASE.'..'.SHIP_END;

    Process::fake([
        'git rev-parse --abbrev-ref HEAD' => Process::result("main\n"),
        'git status --porcelain --untracked-files=no' => Process::result(),
        "git fetch --quiet origin 'main'" => Process::result(),
        "git rebase --quiet 'origin/main'" => Process::result(),
        "git rev-list --count 'origin/main..HEAD'" => Process::result("2\n"),
        "git log --reverse --format=%at 'origin/main..HEAD'" => Process::result((now()->getTimestamp() - 2 * 3600)."\n".(now()->getTimestamp() - 600)."\n"),
        "git diff --numstat 'origin/main..HEAD'" => Process::result("12\t3\tapp/Models/Order.php\n40\t0\ttests/Feature/Orders/OrderTotalTest.php\n"),
        "git diff --name-only --diff-filter=AM 'origin/main..HEAD' -- database/migrations" => Process::result(),
        'composer ci:check' => Process::result('All checks passed.'),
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
        'gh api repos/acme/cafe/commits/'.SHIP_END.' --jq .author.login' => Process::result("alice\n"),
        'gh api repos/acme/cafe/statuses/*' => Process::result(),
        'git rebase --abort' => Process::result(),
        ...$overrides,
    ]);
}

/**
 * Ship from a project whose .env holds `$file`, with `$live` in the real process environment, as
 * after Laravel loaded the file (it writes what it loads there too, but never overwrites what the
 * shell set). Cleans both up afterwards.
 *
 * @param  array<string, string>  $file
 * @param  array<string, string>  $live
 */
function shipWithEnvironment(array $file, array $live): void
{
    $environment = sys_get_temp_dir().'/shipkit-ship-env-'.uniqid();
    mkdir($environment);
    file_put_contents("{$environment}/.env", implode("\n", array_map(fn (string $key, string $value): string => "{$key}={$value}", array_keys($file), $file))."\n");
    app()->useEnvironmentPath($environment);

    foreach ($live as $key => $value) {
        putenv("{$key}={$value}");
    }

    fakeShip();

    try {
        test()->artisan('shipkit:ship')->assertSuccessful()->run();
    } finally {
        foreach (array_keys($live) as $key) {
            putenv($key);
        }

        unlink("{$environment}/.env");
        rmdir($environment);
    }
}

/**
 * Pretend every program is installed except the ones named.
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

beforeEach(function () {
    Process::preventStrayProcesses();
    config([
        'shipkit.workflow.trunk' => 'main',
        'shipkit.workflow.require_approval' => false,
        'shipkit.ship.batch_lines' => 400,
        'shipkit.ship.review' => 'now',
        'shipkit.review.runner' => 'claude',
        'shipkit.review.fallback' => 'codex',
    ]);
    shipWithout();
});

it('checks, pushes, then reviews what it pushed', function () {
    fakeShip();

    $this->artisan('shipkit:ship')
        ->expectsOutputToContain('Pushed 2 commits to main')
        ->expectsOutputToContain('no findings')
        ->assertSuccessful();

    Process::assertRan("git push --quiet origin 'HEAD:main'");
    Process::assertRan(fn ($process) => str_starts_with($process->command, 'claude -p ') && str_contains($process->command, SHIP_BASE.'..'.SHIP_END));
    Process::assertRan(fn ($process) => str_starts_with($process->command, 'gh api repos/acme/cafe/statuses/'.SHIP_END.' -f state=success '));
});

it('runs the checks without the variables the app loaded from .env, as a terminal would', function () {
    shipWithEnvironment(
        file: ['SHIPKIT_APP_STAGE' => 'local', 'SHIPKIT_SESSION_STORE' => 'database'],
        live: ['SHIPKIT_APP_STAGE' => 'local', 'SHIPKIT_SESSION_STORE' => 'database'],
    );

    Process::assertRan(fn ($process) => $process->command === 'composer ci:check'
        && ($process->environment['SHIPKIT_APP_STAGE'] ?? null) === false
        && ($process->environment['SHIPKIT_SESSION_STORE'] ?? null) === false);
});

it('keeps a variable the shell set even when .env defines it too', function () {
    shipWithEnvironment(
        file: ['SHIPKIT_FROM_DOTENV' => '1', 'SHIPKIT_FROM_SHELL' => 'dotenv'],
        live: ['SHIPKIT_FROM_DOTENV' => '1', 'SHIPKIT_FROM_SHELL' => 'shell'],
    );

    Process::assertRan(fn ($process) => $process->command === 'composer ci:check'
        && ($process->environment['SHIPKIT_FROM_DOTENV'] ?? null) === false
        && ! array_key_exists('SHIPKIT_FROM_SHELL', $process->environment));
});

it('refuses a detached HEAD or uncommitted changes', function (Closure $overrides, string $message) {
    fakeShip($overrides());

    $this->artisan('shipkit:ship')
        ->expectsOutputToContain($message)
        ->assertFailed();

    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'git push'));
})->with([
    'a detached HEAD' => [fn (): array => ['git rev-parse --abbrev-ref HEAD' => Process::result("HEAD\n")], 'HEAD is detached'],
    'uncommitted changes' => [fn (): array => ['git status --porcelain --untracked-files=no' => Process::result(" M app/Models/Order.php\n")], 'uncommitted changes'],
]);

it('refuses to ship, before checking or pushing anything, when the review could not run', function (Closure $setUp, string $message) {
    fakeShip($setUp());

    $this->artisan('shipkit:ship')
        ->expectsOutputToContain($message)
        ->assertFailed();

    Process::assertNotRan('composer ci:check');
    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'git push'));
})->with([
    'claude missing' => [function (): array {
        shipWithout('claude', 'codex');

        return [];
    }, 'None of the configured review runners (claude, codex) are installed'],
    'gh missing' => [function (): array {
        shipWithout('gh');

        return [];
    }, 'gh is not installed'],
    'gh signed out' => [fn (): array => ['gh auth status' => Process::result('', 'You are not logged into any GitHub hosts.', 1)], 'gh is not signed in'],
    'origin not on GitHub' => [fn (): array => ['git remote get-url origin' => Process::result("git@gitlab.com:acme/cafe.git\n")], 'origin remote is not on GitHub'],
]);

it('names shipkit:doctor --fix and --review=later when the review could not run', function () {
    shipWithout('claude', 'codex');
    fakeShip();

    expect(Artisan::call('shipkit:ship'))->toBe(1)
        ->and(Artisan::output())->toContain('php artisan shipkit:doctor --fix')->toContain('--review=later');
});

it('ships without claude or gh when the review is left for later', function () {
    shipWithout('claude', 'gh');
    fakeShip(['gh auth status' => Process::result('', 'You are not logged into any GitHub hosts.', 1)]);

    $this->artisan('shipkit:ship --review=later')
        ->expectsOutputToContain('Pushed 2 commits to main')
        ->assertSuccessful();
});

it('ships a short-lived branch to the trunk, and moves the local trunk up to it', function () {
    fakeShip([
        'git rev-parse --abbrev-ref HEAD' => Process::result("order-total\n"),
        "git merge-base --is-ancestor 'main' HEAD" => Process::result(),
        "git branch -f 'main' HEAD" => Process::result(),
    ]);

    $this->artisan('shipkit:ship')
        ->expectsOutputToContain('Pushed 2 commits to main')
        ->expectsOutputToContain('`order-total` is fully shipped')
        ->assertSuccessful();

    Process::assertRan("git push --quiet origin 'HEAD:main'");
    Process::assertNotRan(fn ($process) => str_contains($process->command, "origin 'order-total'") || str_contains($process->command, 'HEAD:order-total'));
    Process::assertRan("git branch -f 'main' HEAD");
});

it('leaves a local trunk that has its own commits alone', function () {
    fakeShip([
        'git rev-parse --abbrev-ref HEAD' => Process::result("order-total\n"),
        "git merge-base --is-ancestor 'main' HEAD" => Process::result('', '', 1),
    ]);

    $this->artisan('shipkit:ship')
        ->expectsOutputToContain('Left the local main as it is')
        ->assertSuccessful();

    Process::assertNotRan("git branch -f 'main' HEAD");
});

it('warns when the work was held back too long, but still ships it', function (int $hoursOld, bool $warns) {
    fakeShip(["git log --reverse --format=%at 'origin/main..HEAD'" => Process::result((now()->getTimestamp() - $hoursOld * 3600)."\n")]);

    $command = $this->artisan('shipkit:ship');
    $warns
        ? $command->expectsOutputToContain("{$hoursOld} hours old")
        : $command->doesntExpectOutputToContain('hours old');
    $command->assertSuccessful()->run();

    Process::assertRan("git push --quiet origin 'HEAD:main'");
})->with([
    'a day and a half' => [36, true],
    'a few hours' => [3, false],
]);

it('undoes a rebase that conflicts, and pushes nothing', function () {
    fakeShip(["git rebase --quiet 'origin/main'" => Process::result('', 'CONFLICT (content): Merge conflict in app/Models/Order.php', 1)]);

    $this->artisan('shipkit:ship')
        ->expectsOutputToContain('conflict with origin/main')
        ->assertFailed();

    Process::assertRan('git rebase --abort');
    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'git push'));
});

it('says so when there is nothing to ship', function () {
    fakeShip(["git rev-list --count 'origin/main..HEAD'" => Process::result("0\n")]);

    $this->artisan('shipkit:ship')
        ->expectsOutputToContain('Nothing to ship')
        ->assertSuccessful();

    Process::assertNotRan('composer ci:check');
});

it('pushes nothing when a check fails', function () {
    fakeShip(['composer ci:check' => Process::result('', 'FAILED  Tests\\Feature\\Orders\\OrderTotalTest', 1)]);

    $this->artisan('shipkit:ship')
        ->expectsOutputToContain('OrderTotalTest')
        ->expectsOutputToContain('nothing was pushed')
        ->assertFailed();

    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'git push'));
});

it('pushes nothing when the commits weaken a protected test', function () {
    fakeShip([
        "git show 'HEAD:tests/ArchitectureTest.php'" => Process::result('', 'fatal: does not exist', 128),
        "git log --format=%B 'origin/main..HEAD'" => Process::result("Tidy the tests\n"),
    ]);

    $this->artisan('shipkit:ship')
        ->expectsOutputToContain('tests/ArchitectureTest.php was deleted')
        ->expectsOutputToContain('nothing was pushed')
        ->assertFailed();

    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'git push'));
});

it('warns about a big batch, but still ships it', function () {
    fakeShip(["git diff --numstat 'origin/main..HEAD'" => Process::result("390\t20\tapp/Models/Order.php\n")]);

    $this->artisan('shipkit:ship')
        ->expectsOutputToContain('changes 410 lines')
        ->assertSuccessful();

    Process::assertRan("git push --quiet origin 'HEAD:main'");
});

it('warns about a migration that drops or renames, but still ships it', function (string $up, bool $warns) {
    $migration = 'database/migrations/2026_12_08_000000_change_orders_table.php';
    $source = "<?php\n\nreturn new class extends Migration\n{\n    public function up(): void\n    {\n        {$up}\n    }\n\n    public function down(): void\n    {\n        Schema::dropIfExists('orders');\n    }\n};\n";

    fakeShip([
        "git diff --name-only --diff-filter=AM 'origin/main..HEAD' -- database/migrations" => Process::result("{$migration}\n"),
        "git show 'HEAD:{$migration}'" => Process::result($source),
    ]);

    $command = $this->artisan('shipkit:ship');

    if ($warns) {
        $command->expectsOutputToContain($migration);
    } else {
        $command->doesntExpectOutputToContain('expand, then contract');
    }

    $command->assertSuccessful()->run();

    Process::assertRan("git push --quiet origin 'HEAD:main'");
})->with([
    'dropping a column' => ["Schema::table('orders', fn (Blueprint \$table) => \$table->dropColumn('total'));", true],
    'renaming a column' => ["Schema::table('orders', fn (Blueprint \$table) => \$table->renameColumn('total', 'amount'));", true],
    'changing a column' => ["Schema::table('orders', fn (Blueprint \$table) => \$table->string('note')->nullable()->change());", true],
    'dropping a table' => ["Schema::drop('legacy_orders');", true],
    'adding a column, with a drop only in down()' => ["Schema::table('orders', fn (Blueprint \$table) => \$table->string('note')->nullable());", false],
]);

it('leaves lock files and generated code out of the batch size', function () {
    fakeShip(["git diff --numstat 'origin/main..HEAD'" => Process::result("900\t300\tcomposer.lock\n500\t0\tresources/js/routes/orders/index.ts\n10\t2\tapp/Models/Order.php\n")]);

    $this->artisan('shipkit:ship')
        ->doesntExpectOutputToContain('lines, more than')
        ->assertSuccessful();
});

it('rebases, checks again, and pushes when someone pushed first', function () {
    fakeShip([
        "git push --quiet origin 'HEAD:main'" => Process::sequence([
            Process::result('', " ! [rejected]        HEAD -> main (fetch first)\nerror: failed to push some refs", 1),
            Process::result(),
        ]),
        'git rev-list --count '.SHIP_BASE.'..HEAD' => Process::result("3\n"),
    ]);

    $this->artisan('shipkit:ship')
        ->expectsOutputToContain('Someone pushed to main first')
        ->expectsOutputToContain('Pushed 3 commits to main')
        ->assertSuccessful();

    Process::assertRanTimes("git rebase --quiet 'origin/main'", 2);
    Process::assertRanTimes('composer ci:check', 2);
    Process::assertRanTimes("git push --quiet origin 'HEAD:main'", 2);
});

it('fails, with nothing pushed, when the push fails for another reason', function () {
    fakeShip(["git push --quiet origin 'HEAD:main'" => Process::result('', 'remote: Permission to acme/cafe.git denied', 1)]);

    $this->artisan('shipkit:ship')
        ->expectsOutputToContain('Permission to acme/cafe.git denied')
        ->assertFailed();

    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'claude -p '));
});

it('leaves the review for later when asked', function () {
    fakeShip();

    $this->artisan('shipkit:ship --review=later')
        ->expectsOutputToContain('php artisan shipkit:review '.SHIP_BASE.'..'.SHIP_END.' --publish')
        ->assertSuccessful();

    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'claude -p '));
});

it('skips local runner preflight and local review when reviews run in CI, after verifying the team API key secret', function () {
    config(['shipkit.ship.review' => 'ci']);
    shipWithout('claude', 'codex');
    fakeShip([
        "gh secret list --repo 'acme/cafe' --json name --jq '.[].name'" => Process::result("ANTHROPIC_API_KEY\n"),
    ]);

    $this->artisan('shipkit:ship')
        ->expectsOutputToContain('GitHub Actions will review '.SHIP_BASE.'..'.SHIP_END)
        ->assertSuccessful();

    Process::assertRan("gh secret list --repo 'acme/cafe' --json name --jq '.[].name'");
    Process::assertRan("git push --quiet origin 'HEAD:main'");
    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'claude -p ') || str_starts_with($process->command, 'codex exec '));
});

it('refuses to ship in CI review mode when the runner API key secret is missing or unreadable', function (Closure $secretResult, string $expectedMessage) {
    config(['shipkit.ship.review' => 'ci']);
    shipWithout('claude');
    fakeShip([
        "gh secret list --repo 'acme/cafe' --json name --jq '.[].name'" => $secretResult(),
    ]);

    $this->artisan('shipkit:ship')
        ->expectsOutputToContain($expectedMessage)
        ->assertFailed();

    Process::assertNotRan('composer ci:check');
    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'git push'));
})->with([
    'missing secret' => [fn (): FakeProcessResult => Process::result("LARAVEL_CLOUD_DEPLOY_HOOK\n"), 'has no ANTHROPIC_API_KEY or OPENAI_API_KEY secret'],
    'secret list fails' => [fn (): FakeProcessResult => Process::result('', 'HTTP 403', 1), 'Could not verify the ANTHROPIC_API_KEY repository secret'],
]);

it('keeps the push, and succeeds, when the review finds problems or does not finish', function (Closure $overrides) {
    fakeShip($overrides());

    $this->artisan('shipkit:ship')->assertSuccessful();

    Process::assertRan("git push --quiet origin 'HEAD:main'");
})->with([
    'findings' => [fn (): array => [
        'claude -p *' => Process::result((string) json_encode(['structured_output' => ['findings' => [['severity' => 'fix-first', 'summary' => 'a check was weakened']], 'report' => 'A check was weakened.']])),
        'gh issue create *' => Process::result("https://github.com/acme/cafe/issues/90\n"),
    ]],
    'no result' => [fn (): array => ['claude -p *' => Process::result('', 'Error: usage limit reached', 1)]],
]);

it('refuses a review option it does not know', function () {
    fakeShip();

    $this->artisan('shipkit:ship --review=never')
        ->expectsOutputToContain('--review takes now, ci, or later')
        ->assertFailed();
});

it('checks codex instead of claude in preflight when codex is the configured review runner', function () {
    config(['shipkit.review.runner' => 'codex']);
    shipWithout('claude');
    fakeShip([
        'codex exec *' => Process::result((string) json_encode(['findings' => [], 'report' => 'Consistent with the rules.'])),
    ]);

    $this->artisan('shipkit:ship')
        ->expectsOutputToContain('Pushed 2 commits to main')
        ->assertSuccessful();

    Process::assertRan(fn ($process) => str_starts_with($process->command, 'codex exec '));
    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'claude -p '));
});

it('refuses to ship before checking when codex is configured but missing, or the runner is unsupported', function (string $runner, Closure $setUp, string $message) {
    config(['shipkit.review.runner' => $runner]);
    $setUp();
    fakeShip();

    $this->artisan('shipkit:ship')
        ->expectsOutputToContain($message)
        ->assertFailed();

    Process::assertNotRan('composer ci:check');
    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'git push'));
})->with([
    'codex missing' => ['codex', fn () => shipWithout('codex'), 'codex is not installed'],
    'antigravity unsupported' => ['antigravity', fn () => null, 'not supported yet'],
]);

it('refuses pull request mode when checked out on the trunk', function () {
    config(['shipkit.workflow.require_approval' => true]);
    fakeShip();

    $this->artisan('shipkit:ship')
        ->expectsOutputToContain('Pull request mode requires a topic branch, not `main`')
        ->assertFailed();

    Process::assertNotRan('composer ci:check');
});

it('pushes a topic branch, opens a pull request, and runs a PR review when require_approval is true', function () {
    config(['shipkit.workflow.require_approval' => true]);
    fakeShip([
        'git rev-parse --abbrev-ref HEAD' => Process::result("feat/order-total\n"),
        "git push --quiet --force-with-lease -u origin 'feat/order-total'" => Process::result(),
        "gh pr view 'feat/order-total' --repo 'acme/cafe' --json number,url" => Process::result('', 'no pull requests found', 1),
        "gh pr create --repo 'acme/cafe' --base 'main' --head 'feat/order-total' --fill" => Process::result("https://github.com/acme/cafe/pull/42\n"),
        "gh pr view '42' --repo 'acme/cafe' --json baseRefOid,headRefOid" => Process::result((string) json_encode([
            'baseRefOid' => SHIP_BASE,
            'headRefOid' => SHIP_END,
        ])),
        "git cat-file -e '".SHIP_BASE."^{commit}'" => Process::result(),
        "git cat-file -e '".SHIP_END."^{commit}'" => Process::result(),
    ]);

    expect(Artisan::call('shipkit:ship'))->toBe(0)
        ->and(Artisan::output())
        ->toContain('Pushed 2 commits to `feat/order-total` and opened pull request #42: https://github.com/acme/cafe/pull/42');

    Process::assertRan("git push --quiet --force-with-lease -u origin 'feat/order-total'");
    Process::assertRan("gh pr create --repo 'acme/cafe' --base 'main' --head 'feat/order-total' --fill");
    Process::assertNotRan("git push --quiet origin 'HEAD:main'");
});

it('reuses an existing open pull request when shipping a topic branch with --pr --review=later', function () {
    fakeShip([
        'git rev-parse --abbrev-ref HEAD' => Process::result("feat/order-total\n"),
        "git push --quiet --force-with-lease -u origin 'feat/order-total'" => Process::result(),
        "gh pr view 'feat/order-total' --repo 'acme/cafe' --json number,url" => Process::result((string) json_encode([
            'number' => 42,
            'url' => 'https://github.com/acme/cafe/pull/42',
        ])),
    ]);

    expect(Artisan::call('shipkit:ship', ['--pr' => true, '--review' => 'later']))->toBe(0)
        ->and(Artisan::output())
        ->toContain('updated pull request #42: https://github.com/acme/cafe/pull/42')
        ->toContain('php artisan shipkit:review --pr=42 --publish');

    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'gh pr create'));
    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'claude -p '));
});

it('leaves pull request review to GitHub Actions when shipping with --pr --review=ci', function () {
    config(['shipkit.ship.review' => 'ci']);
    shipWithout('claude', 'codex');
    fakeShip([
        'git rev-parse --abbrev-ref HEAD' => Process::result("feat/order-total\n"),
        "gh secret list --repo 'acme/cafe' --json name --jq '.[].name'" => Process::result("ANTHROPIC_API_KEY\n"),
        "git push --quiet --force-with-lease -u origin 'feat/order-total'" => Process::result(),
        "gh pr view 'feat/order-total' --repo 'acme/cafe' --json number,url" => Process::result((string) json_encode([
            'number' => 42,
            'url' => 'https://github.com/acme/cafe/pull/42',
        ])),
    ]);

    expect(Artisan::call('shipkit:ship', ['--pr' => true]))->toBe(0)
        ->and(Artisan::output())
        ->toContain('updated pull request #42: https://github.com/acme/cafe/pull/42')
        ->toContain('The pull request review will run in GitHub Actions.')
        ->not->toContain('php artisan shipkit:review --pr=42');

    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'claude -p '));
    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'codex exec '));
});

it('warns and ships using the codex fallback when claude is missing on PATH', function () {
    shipWithout('claude');
    fakeShip([
        'codex exec *' => Process::result((string) json_encode(['findings' => [], 'report' => 'Consistent with the rules.'])),
    ]);

    expect(Artisan::call('shipkit:ship'))->toBe(0)
        ->and(Artisan::output())
        ->toContain('Claude Code (claude) is not installed; the post-push review will fall back to Codex.')
        ->toContain('Pushed 2 commits to main')
        ->toContain('(via Codex)');

    Process::assertRan(fn ($process) => str_starts_with($process->command, 'codex exec '));
    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'claude -p '));
});

it('falls back to codex after push when claude hits a usage limit, and reminds about review-audit if both fail', function (bool $codexSucceeds) {
    fakeShip([
        'claude -p *' => Process::result('', "You've hit your 5-hour limit", 1),
        'codex exec *' => $codexSucceeds
            ? Process::result((string) json_encode(['findings' => [], 'report' => 'Looks good.']))
            : Process::result('', 'ERROR: {"error":{"message":"Quota exceeded"}}', 1),
    ]);

    expect(Artisan::call('shipkit:ship'))->toBe(0);

    $output = Artisan::output();

    if ($codexSucceeds) {
        expect($output)
            ->toContain('falling back to Codex')
            ->toContain('(via Codex)');
        Process::assertRan(fn ($process) => str_starts_with($process->command, 'gh api repos/acme/cafe/statuses/'.SHIP_END));
    } else {
        expect($output)
            ->toContain('no independent review finished and no shipkit/review status was set')
            ->toContain('shipkit:review-audit and shipkit:doctor will flag it');
        Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'gh api repos/acme/cafe/statuses/'));
    }
})->with([
    'codex fallback succeeds' => [true],
    'all runners fail' => [false],
]);

it('warns and allows shipping in CI review mode when only the fallback API key secret is set', function () {
    config(['shipkit.ship.review' => 'ci']);
    shipWithout('claude', 'codex');
    fakeShip([
        "gh secret list --repo 'acme/cafe' --json name --jq '.[].name'" => Process::result("OPENAI_API_KEY\n"),
    ]);

    expect(Artisan::call('shipkit:ship'))->toBe(0)
        ->and(Artisan::output())
        ->toContain('has no ANTHROPIC_API_KEY secret; CI reviews will fall back to Codex.');
});
