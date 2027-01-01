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
        'shipkit.workflow.require_approval' => false,
        'shipkit.ship.batch_lines' => 400,
        'shipkit.ship.review' => 'now',
        'shipkit.review.runner' => 'claude',
        'shipkit.review.fallback' => 'codex',
    ]);
    shipWithout();
    app()->useStoragePath(storage_path('framework/testing/ship-'.Str::uuid()));
});

afterEach(function () {
    File::deleteDirectory(storage_path());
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
    'uncommitted changes' => [fn (): array => ['git status --porcelain --untracked-files=all' => Process::result(" M app/Models/Order.php\n")], 'uncommitted changes'],
]);

it('refuses untracked files, which the checks would see and the push would leave out', function () {
    fakeShip(['git status --porcelain --untracked-files=all' => Process::result("?? app/Models/Invoice.php\n?? \"notes to self.txt\"\n")]);

    expect(Artisan::call('shipkit:ship'))->toBe(1)
        ->and(Artisan::output())->toContain('app/Models/Invoice.php')->toContain('notes to self.txt');

    Process::assertNotRan('composer ci:check');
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

it('moves the checkout new sessions start from, when the trunk is checked out there', function () {
    fakeShip([
        'git rev-parse --abbrev-ref HEAD' => Process::result("order-total\n"),
        "git merge-base --is-ancestor 'main' HEAD" => Process::result(),
        'git worktree list --porcelain' => Process::result('worktree '.base_path()."\nHEAD ".SHIP_BASE."\nbranch refs/heads/main\n"),
        'git status --porcelain --untracked-files=no' => Process::result(),
        "git merge --ff-only --quiet '".SHIP_END."'" => Process::result(),
        "git diff --name-only '".SHIP_END."' '".SHIP_END."'" => Process::result("app/Models/Order.php\n"),
    ]);

    $this->artisan('shipkit:ship')
        ->expectsOutputToContain('Moved main, checked out in')
        ->assertSuccessful();

    Process::assertNotRan("git branch -f 'main' HEAD");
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

    Process::assertRan("git push --quiet origin 'HEAD:main'");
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
    'a refused push' => [fn (): array => ["git push --quiet origin 'HEAD:main'" => Process::result('', 'remote: Permission denied', 1)], 5],
    'a trunk that keeps moving' => [fn (): array => ["git push --quiet origin 'HEAD:main'" => Process::result('', ' ! [rejected]        HEAD -> main (non-fast-forward)', 1)], 5],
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

it('shows why a ruleset or hook refused the push, instead of rebasing again', function () {
    fakeShip(["git push --quiet origin 'HEAD:main'" => Process::result('', "remote: GH013: Repository rule violations found\n ! [remote rejected] HEAD -> main (push declined due to repository rule violations)\nerror: failed to push some refs", 1)]);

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
    Process::assertRanTimes('git status --porcelain --untracked-files=all', 2);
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

    Artisan::call('shipkit:ship');

    if ($free === null) {
        $tryLock();
    }

    expect($free)->toBeTrue();
})->with([
    'during the review' => [fn (): array => []],
    'after a failed check' => [fn (): array => ['composer ci:check' => Process::result('', 'FAILED', 1)]],
]);

it('ends by asking for the output table, with links to production', function (string $options) {
    config(['shipkit.workflow.production_url' => 'https://cafe.example.com']);
    fakeShip();

    expect(Artisan::call("shipkit:ship {$options}"))->toBe(0)
        ->and(trim(Artisan::output()))->toEndWith('with links to https://cafe.example.com: the output table in .ai/rules/general.md.');
})->with(['after the review' => '', 'when the review is left for later' => '--review=later']);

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
