<?php

use App\Console\Commands\ShipCommand;
use App\Support\Ship\ShipLock;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\FakeProcessResult;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyTimeout;
use Symfony\Component\Process\Process as SymfonyProcess;

uses(TestCase::class);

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

beforeEach(function () {
    Process::preventStrayProcesses();
    config([
        'shipkit.workflow.trunk' => 'main',
        'shipkit.ship.review_paths' => ['app/Actions/Auth', 'app/Policies'],
        'shipkit.review.runner' => 'claude',
        'shipkit.review.fallback' => 'codex',
    ]);
    shipWithout();
    app()->useStoragePath(storage_path('framework/testing/ship-'.Str::uuid()));
});

afterEach(function () {
    File::deleteDirectory(storage_path());
});

const CHANGED_SINCE_PUSH = 'git diff --name-only '.SHIP_BASE.' '.SHIP_END.' -- *';

it('checks, then pushes exactly the commit it checked', function () {
    fakeShip();

    $this->artisan('shipkit:ship')
        ->expectsOutputToContain('Pushed 2 commits to main')
        ->assertSuccessful();

    Process::assertRan('composer ci:check');
    Process::assertRan(SHIP_PUSH);
    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'claude -p '));
});

it('pushes nothing when the folder changed while the checks ran', function (Closure $overrides, string $message) {
    fakeShip($overrides());

    $this->artisan('shipkit:ship')
        ->expectsOutputToContain($message)
        ->assertFailed();

    Process::assertRan('composer ci:check');
    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'git push'));
})->with([
    'another commit' => [fn (): array => ['git rev-parse HEAD' => Process::sequence([
        Process::result(SHIP_END."\n"),
        Process::result(SHIP_END."\n"),
        Process::result(SHIP_BASE."\n"),
    ])], 'Someone committed in this folder'],
    'another edit' => [fn (): array => ['git status --porcelain --untracked-files=all' => Process::sequence([
        Process::result(),
        Process::result(" M app/Models/Invoice.php\n"),
    ])], 'app/Models/Invoice.php'],
]);

it('reviews a push only when it touches what must not go wrong, or when asked', function (string $options, Closure $overrides, bool $reviews) {
    fakeShip($overrides());

    $this->artisan("shipkit:ship {$options}")->assertSuccessful();

    Process::assertRan('git diff --name-only '.SHIP_BASE.' '.SHIP_END." -- 'app/Actions/Auth' 'app/Policies'");
    $isReview = fn ($process): bool => str_starts_with($process->command, 'claude -p ') && str_contains($process->command, SHIP_BASE.'..'.SHIP_END);
    $reviews ? Process::assertRan($isReview) : Process::assertNotRan($isReview);
})->with([
    'an ordinary change' => ['', fn (): array => [], false],
    'a policy' => ['', fn (): array => [CHANGED_SINCE_PUSH => Process::result("app/Policies/OrderPolicy.php\n")], true],
    'paths it cannot read' => ['', fn (): array => [CHANGED_SINCE_PUSH => Process::result('', 'fatal', 128)], true],
]);

it('reviews any push with --review', function () {
    fakeShip();

    $this->artisan('shipkit:ship --review')->assertSuccessful();

    Process::assertRan(fn ($process) => str_starts_with($process->command, 'claude -p '));
});

it('keeps the push, and succeeds, when the review finds problems or cannot run', function (Closure $overrides, string $expected) {
    fakeShip($overrides());

    expect(Artisan::call('shipkit:ship --review'))->toBe(0)
        ->and(Artisan::output())->toContain($expected);

    Process::assertRan(SHIP_PUSH);
})->with([
    'findings' => [fn (): array => ['claude -p *' => reviewerFinds([['severity' => 'fix-first', 'summary' => 'a check was weakened']])], 'Fix the fix-first findings now'],
    'no result' => [fn (): array => [
        'claude -p *' => Process::result('', 'Error: usage limit reached', 1),
        'codex exec *' => Process::result('', 'ERROR: {"error":{"message":"Quota exceeded"}}', 1),
    ], 'nobody reviewed it'],
    'no reviewer installed' => [function (): array {
        shipWithout('claude', 'codex');

        return [];
    }, 'nobody reviewed it'],
]);

it('ships an ordinary change without gh or a reviewer', function () {
    shipWithout('claude', 'codex', 'gh');
    fakeShip(['gh run list *' => Process::result('', 'command not found: gh', 127)]);

    $this->artisan('shipkit:ship')
        ->expectsOutputToContain('Pushed 2 commits to main')
        ->assertSuccessful();
});

it('ends by sending the agent to the user, with CI watched in the background', function () {
    config(['shipkit.workflow.production_url' => 'https://cafe.example.com']);
    fakeShip();

    expect(Artisan::call('shipkit:ship'))->toBe(0)
        ->and(Artisan::output())
        ->toContain('where to see it at https://cafe.example.com')
        ->toContain('gh run list --workflow tests.yml --commit '.SHIP_END);
});

it('refuses a detached HEAD', function () {
    fakeShip(['git rev-parse --abbrev-ref HEAD' => Process::result("HEAD\n")]);

    $this->artisan('shipkit:ship')
        ->expectsOutputToContain('HEAD is detached')
        ->assertFailed();

    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'git push'));
});

it('refuses uncommitted and untracked files by name, and says whose files to leave alone', function () {
    fakeShip(['git status --porcelain --untracked-files=all' => Process::result(" M app/Models/Order.php\n?? app/Models/Invoice.php\n")]);

    expect(Artisan::call('shipkit:ship'))->toBe(1)
        ->and(Artisan::output())
        ->toContain('app/Models/Order.php, app/Models/Invoice.php')
        ->toContain('Not yours?')
        ->toContain('shipkit:worktree')
        ->not->toContain('stash');

    Process::assertNotRan('composer ci:check');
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

it('says how to finish or undo a rebase that is in progress', function () {
    File::ensureDirectoryExists(storage_path('rebase-merge'));
    fakeShip([
        'git rev-parse --abbrev-ref HEAD' => Process::result("HEAD\n"),
        'git rev-parse --path-format=absolute --git-path rebase-merge --git-path rebase-apply' => Process::result(storage_path('rebase-merge')."\n".storage_path('rebase-apply')."\n"),
    ]);

    expect(Artisan::call('shipkit:ship'))->toBe(1)
        ->and(Artisan::output())->toContain('git rebase --continue')->toContain('git rebase --abort')->not->toContain('HEAD is detached');
});

it('ships a short-lived branch to the trunk, and moves the local trunk up to it', function () {
    fakeShip([
        'git rev-parse --abbrev-ref HEAD' => Process::result("order-total\n"),
        "git merge-base --is-ancestor 'main' ".SHIP_END => Process::result(),
        "git branch -f 'main' ".SHIP_END => Process::result(),
    ]);

    $this->artisan('shipkit:ship')
        ->expectsOutputToContain('Pushed 2 commits to main')
        ->expectsOutputToContain('`order-total` is fully shipped')
        ->assertSuccessful();

    Process::assertRan(SHIP_PUSH);
    Process::assertNotRan(fn ($process) => str_contains($process->command, "origin 'order-total'") || str_contains($process->command, 'HEAD:order-total'));
    Process::assertRan("git branch -f 'main' ".SHIP_END);
});

it('moves the checkout new sessions start from, when the trunk is checked out there', function () {
    fakeShip([
        'git rev-parse --abbrev-ref HEAD' => Process::result("order-total\n"),
        "git merge-base --is-ancestor 'main' ".SHIP_END => Process::result(),
        'git worktree list --porcelain' => Process::result('worktree '.base_path()."\nHEAD ".SHIP_BASE."\nbranch refs/heads/main\n"),
        'git status --porcelain --untracked-files=no' => Process::result(),
        "git merge --ff-only --quiet '".SHIP_END."'" => Process::result(),
        "git diff --name-only '".SHIP_END."' '".SHIP_END."'" => Process::result("app/Models/Order.php\n"),
    ]);

    $this->artisan('shipkit:ship')
        ->expectsOutputToContain('Moved main, checked out in')
        ->assertSuccessful();

    Process::assertNotRan("git branch -f 'main' ".SHIP_END);
});

it('leaves a local trunk that has its own commits alone', function () {
    fakeShip([
        'git rev-parse --abbrev-ref HEAD' => Process::result("order-total\n"),
        "git merge-base --is-ancestor 'main' ".SHIP_END => Process::result('', '', 1),
    ]);

    $this->artisan('shipkit:ship')
        ->expectsOutputToContain('Left the local main as it is')
        ->assertSuccessful();

    Process::assertNotRan("git branch -f 'main' ".SHIP_END);
});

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

it('shows only what failed, and keeps the full output in a file', function () {
    $passed = '{"tool":"phpstan","result":"passed","errors":0}';
    $failed = '{"tool":"pest","result":"failed","tests":2,"passed":1,"failed":1,"failures":[{"test":"OrderTotalTest::it_adds_up","file":"'.base_path('tests/OrderTotalTest.php').'","line":12,"message":"Expected <info>3</info>."}]}';
    fakeShip(['composer ci:check' => Process::result("pass: All 205 files are correctly formatted\n{$passed}{$failed}\n", 'Script @test was called via ci:check', 1)]);

    Artisan::call('shipkit:ship');

    $log = storage_path('logs/ship-ci-check.log');
    expect(Artisan::output())
        ->toContain("FAILED OrderTotalTest::it_adds_up\n  at tests/OrderTotalTest.php:12\n  Expected <info>3</info>.")
        ->toContain("Full output: {$log}")
        ->not->toContain('correctly formatted')
        ->not->toContain('phpstan')
        ->and(File::get($log))->toContain('correctly formatted')->toContain('phpstan')->toContain('was called via ci:check');
});

it('prints nothing of the checks when they pass', function () {
    fakeShip(['composer ci:check' => Process::result('All checks passed.')]);

    expect(Artisan::call('shipkit:ship'))->toBe(0)
        ->and(Artisan::output())->not->toContain('All checks passed.');
});

it('runs the browser tests before pushing when the frontend changed, and only then', function (string $changed, int $times) {
    fakeShip([
        "git diff --name-only 'origin/main..HEAD' -- ".implode(' ', ShipCommand::FRONTEND) => Process::result($changed),
        'composer test:browser' => Process::result(),
    ]);

    $this->artisan('shipkit:ship')->assertSuccessful();

    Process::assertRanTimes('composer test:browser', $times);
})->with([
    'a changed page' => ["resources/js/pages/welcome.tsx\n", 1],
    'no frontend change' => ['', 0],
]);

it('pushes nothing when the browser tests fail', function (string $output, int $exitCode, string $message) {
    fakeShip([
        "git diff --name-only 'origin/main..HEAD' -- ".implode(' ', ShipCommand::FRONTEND) => Process::result("resources/js/pages/welcome.tsx\n"),
        'composer test:browser' => Process::result($output, '', 2),
    ]);

    expect(Artisan::call('shipkit:ship'))->toBe($exitCode)
        ->and(Artisan::output())->toContain($message);

    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'git push'));
})->with([
    'a red test' => ['FAILED  Tests\\Browser\\PagesTest', 3, 'PagesTest'],
    'no Chromium' => ['{"tool":"pest","result":"failed","errors":1,"error_details":[{"test":"PagesTest","file":"PagesTest.php","line":1,"message":"Playwright is outdated. Please run [npm install playwright@latest && npx playwright install] in the root directory of your project."}]}', 1, 'npx playwright install --only-shell chromium'],
]);

it('installs the dependencies the rebase changed before checking', function (string $changed, array $installs) {
    $ran = [];
    $record = function ($process) use (&$ran) {
        $ran[] = $process->command;

        return Process::result();
    };
    fakeShip([
        'git diff --name-only '.SHIP_END.' HEAD -- composer.lock package-lock.json' => Process::result($changed),
        'composer install' => $record,
        'npm install' => $record,
        'composer ci:check' => $record,
    ]);

    $this->artisan('shipkit:ship')->assertSuccessful();

    expect($ran)->toBe([...$installs, 'composer ci:check']);
})->with([
    'both' => ["composer.lock\npackage-lock.json\n", ['composer install', 'npm install']],
    'only npm' => ["package-lock.json\n", ['npm install']],
    'neither' => ['', []],
]);

it('checks nothing when the changed dependencies cannot be installed', function () {
    fakeShip([
        'git diff --name-only '.SHIP_END.' HEAD -- composer.lock package-lock.json' => Process::result("composer.lock\n"),
        'composer install' => Process::result('', 'Your requirements could not be resolved', 2),
    ]);

    expect(Artisan::call('shipkit:ship'))->toBe(1)
        ->and(Artisan::output())->toContain('could not be resolved')->toContain('`composer install` failed');

    Process::assertNotRan('composer ci:check');
});

it('warns about a red trunk, but still ships', function (Closure $runs, bool $warns) {
    fakeShip(['gh run list *' => $runs]);

    expect(Artisan::call('shipkit:ship'))->toBe(0);

    $output = Artisan::output();
    $warns
        ? expect($output)->toContain('The last finished CI run on main failed')->toContain('actions/runs/7')
        : expect($output)->not->toContain('last finished CI run');

    Process::assertRan(SHIP_PUSH);
})->with([
    'failed' => [fn () => Process::result('[{"conclusion":"failure","url":"https://github.com/acme/cafe/actions/runs/7"}]'), true],
    'passed' => [fn () => Process::result('[{"conclusion":"success","url":"https://github.com/acme/cafe/actions/runs/7"}]'), false],
    'no runs yet' => [fn () => Process::result('[]'), false],
    'gh fails' => [fn () => Process::result('', 'HTTP 502', 1), false],
    'gh hangs' => [fn () => throw new ProcessTimedOutException(new SymfonyTimeout(new SymfonyProcess(['gh']), SymfonyTimeout::TYPE_GENERAL), new FakeProcessResult), false],
]);

it('exits with a code that says what went wrong', function (Closure $overrides, int $exitCode) {
    fakeShip($overrides());

    expect(Artisan::call('shipkit:ship'))->toBe($exitCode);
})->with([
    'a conflict' => [fn (): array => ["git rebase --quiet 'origin/main'" => Process::result('', 'CONFLICT', 1)], 2],
    'a red check' => [fn (): array => ['composer ci:check' => Process::result('', 'FAILED', 1)], 3],
    'a weakened test' => [fn (): array => ["git show 'HEAD:tests/ArchitectureTest.php'" => Process::result('', 'fatal', 128), "git log --format=%B 'origin/main..HEAD'" => Process::result("Tidy\n")], 3],
    'a refused push' => [fn (): array => [SHIP_PUSH => Process::result('', 'remote: Permission denied', 1)], 5],
    'a trunk that keeps moving' => [fn (): array => [SHIP_PUSH => Process::result('', ' ! [rejected]        HEAD -> main (non-fast-forward)', 1)], 5],
    'anything else' => [fn (): array => ["git fetch --quiet origin 'main'" => Process::result('', 'offline', 128)], 1],
]);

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

it('warns about a migration that drops or renames, ships it, and has it reviewed', function (string $up, bool $warns) {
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

    Process::assertRan(SHIP_PUSH);
    $isReview = fn ($process): bool => str_starts_with($process->command, 'claude -p ');
    $warns ? Process::assertRan($isReview) : Process::assertNotRan($isReview);
})->with([
    'dropping a column' => ["Schema::table('orders', fn (Blueprint \$table) => \$table->dropColumn('total'));", true],
    'renaming a column' => ["Schema::table('orders', fn (Blueprint \$table) => \$table->renameColumn('total', 'amount'));", true],
    'changing a column' => ["Schema::table('orders', fn (Blueprint \$table) => \$table->string('note')->nullable()->change());", true],
    'dropping a table' => ["Schema::drop('legacy_orders');", true],
    'adding a column, with a drop only in down()' => ["Schema::table('orders', fn (Blueprint \$table) => \$table->string('note')->nullable());", false],
]);

it('rebases, checks again, and pushes when someone pushed first', function () {
    fakeShip([
        SHIP_PUSH => Process::sequence([
            Process::result('', " ! [rejected]        HEAD -> main (fetch first)\nerror: failed to push some refs", 1),
            Process::result(),
        ]),
        "git rev-list --count 'origin/main..HEAD'" => Process::sequence([
            Process::result("2\n"),
            Process::result("2\n"),
            Process::result("3\n"),
        ]),
    ]);

    $this->artisan('shipkit:ship')
        ->expectsOutputToContain('Someone pushed to main first')
        ->expectsOutputToContain('Pushed 3 commits to main')
        ->assertSuccessful();

    Process::assertRanTimes("git rebase --quiet 'origin/main'", 2);
    Process::assertRanTimes('composer ci:check', 2);
    Process::assertRanTimes(SHIP_PUSH, 2);
});

it('fails, with nothing pushed, when the push fails for another reason', function () {
    fakeShip([SHIP_PUSH => Process::result('', 'remote: Permission to acme/cafe.git denied', 1)]);

    $this->artisan('shipkit:ship')
        ->expectsOutputToContain('Permission to acme/cafe.git denied')
        ->assertFailed();

    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'claude -p '));
});

it('shows why a ruleset or hook refused the push, instead of rebasing again', function () {
    fakeShip([SHIP_PUSH => Process::result('', "remote: GH013: Repository rule violations found\n ! [remote rejected] HEAD -> main (push declined due to repository rule violations)\nerror: failed to push some refs", 1)]);

    $this->artisan('shipkit:ship')
        ->expectsOutputToContain('GH013: Repository rule violations found')
        ->assertFailed();

    Process::assertRanTimes("git rebase --quiet 'origin/main'", 1);
});

it('waits while another worktree is shipping, then ships', function () {
    fakeShip();
    $other = new ShipLock;
    $other->acquire(shipGitDirectory(), '/worktrees/order-total', 0, fn () => null);
    $waited = false;

    Sleep::fake();
    Sleep::whenFakingSleep(function () use ($other, &$waited): void {
        $waited = true;
        Process::assertNotRan("git rebase --quiet 'origin/main'");
        Process::assertNotRan('composer ci:check');
        $other->release();
    });

    $this->artisan('shipkit:ship')
        ->expectsOutputToContain('Another session is shipping from /worktrees/order-total')
        ->expectsOutputToContain('Pushed 2 commits to main')
        ->assertSuccessful();

    expect($waited)->toBeTrue();
    // Before the wait, after it, and after the checks.
    Process::assertRanTimes('git status --porcelain --untracked-files=all', 3);
});

it('gives up, with nothing checked or pushed, when the other session never finishes', function () {
    fakeShip();
    Sleep::fake();
    $other = new ShipLock;
    $other->acquire(shipGitDirectory(), '/worktrees/order-total', 0, fn () => null);

    try {
        $this->artisan('shipkit:ship')
            ->expectsOutputToContain('Another session is still shipping')
            ->assertExitCode(4)
            ->run();
    } finally {
        $other->release();
    }

    Sleep::assertSleptTimes(ShipCommand::LOCK_TIMEOUT);
    Process::assertNotRan('composer ci:check');
    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'git push'));
});

it('lets the next session ship once it has pushed, or failed', function (Closure $overrides) {
    $free = null;
    $tryLock = function () use (&$free): void {
        $next = new ShipLock;
        $free = ! $next->acquire(shipGitDirectory(), '', 0, fn () => null);
        $next->release();
    };

    fakeShip([
        ...$overrides(),
        'claude -p *' => function () use ($tryLock) {
            $tryLock();

            return reviewerFinds([]);
        },
    ]);

    Artisan::call('shipkit:ship --review');

    if ($free === null) {
        $tryLock();
    }

    expect($free)->toBeTrue();
})->with([
    'during the review' => [fn (): array => []],
    'after a failed check' => [fn (): array => ['composer ci:check' => Process::result('', 'FAILED', 1)]],
]);
