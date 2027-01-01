<?php

use App\Console\Commands\WorktreeCommand;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

uses(TestCase::class);

/**
 * Run git for real in the project under test, which must succeed.
 */
function projectGit(string $arguments, string $in = ''): string
{
    return trim(Process::path(getcwd().$in)->run("git {$arguments}")->throw()->output());
}

function worktreePath(string $name): string
{
    return getcwd().'/'.WorktreeCommand::DIRECTORY."/{$name}";
}

function commitIn(string $name, string $file): void
{
    File::put(worktreePath($name)."/{$file}", 'work');
    projectGit('add .', '/'.WorktreeCommand::DIRECTORY."/{$name}");
    projectGit('commit -qm work', '/'.WorktreeCommand::DIRECTORY."/{$name}");
}

/**
 * Pretend nothing has moved in the worktree for two days.
 */
function leaveIdle(string $name): void
{
    touch(getcwd()."/.git/worktrees/{$name}/logs/HEAD", now()->subDays(2)->getTimestamp());
}

beforeEach(function () {
    config(['shipkit.workflow.trunk' => 'main']);
    Process::fake(['composer setup' => Process::result('Set up.')]);

    $this->startedIn = getcwd();
    $this->sandbox = realpath(sys_get_temp_dir()).'/shipkit-worktree-'.Str::uuid();
    File::makeDirectory("{$this->sandbox}/project", recursive: true);
    chdir("{$this->sandbox}/project");

    projectGit('init -q -b main');
    projectGit('config user.email test@example.com');
    projectGit('config user.name Test');
    projectGit('config commit.gpgsign false');
    File::put('.gitignore', ".env\n/.claude\n");
    File::put('.env.example', "APP_KEY=\nDB_CONNECTION=sqlite\nSHIPKIT_TRUNK=main\n");
    projectGit('add .');
    projectGit('commit -qm start');
    projectGit('init -q --bare ../origin.git');
    projectGit("remote add origin {$this->sandbox}/origin.git");
    projectGit('push -q origin main');
});

afterEach(function () {
    chdir($this->startedIn);
    File::deleteDirectory($this->sandbox);
});

it('creates a worktree on its own branch, cut from the latest trunk, and sets it up', function () {
    projectGit('commit -q --allow-empty -m newer');
    projectGit('push -q origin main');
    $latest = projectGit('rev-parse HEAD');
    projectGit('reset -q --hard HEAD~1');

    $this->artisan('shipkit:worktree orders-export')
        ->expectsOutputToContain('Ready: '.worktreePath('orders-export'))
        ->assertSuccessful();

    expect(projectGit('rev-parse HEAD', '/.claude/worktrees/orders-export'))->toBe($latest)
        ->and(projectGit('rev-parse --abbrev-ref HEAD', '/.claude/worktrees/orders-export'))->toBe('orders-export');
    Process::assertRan(fn ($process) => $process->command === 'composer setup' && $process->path === worktreePath('orders-export'));
});

it('carries over how the project ships, and none of its other settings', function () {
    File::put('.env', "APP_KEY=secret\nDB_CONNECTION=mysql\nSHIPKIT_TRUNK=main\nSHIPKIT_REQUIRE_APPROVAL=true\n");

    $this->artisan('shipkit:worktree orders-export')->assertSuccessful();

    expect(File::get(worktreePath('orders-export').'/.env'))
        ->toContain('SHIPKIT_REQUIRE_APPROVAL=true')
        ->toContain('DB_CONNECTION=sqlite')
        ->not->toContain('secret')
        ->and(substr_count(File::get(worktreePath('orders-export').'/.env'), 'SHIPKIT_TRUNK='))->toBe(1);
});

it('gives each worktree its own dev server port and session cookie, numbered as verify-app numbers it', function () {
    File::put('.env.example', "APP_URL=http://localhost:8000\nDB_CONNECTION=sqlite\n");
    projectGit('commit -qam url');
    projectGit('push -q origin main');

    $settings = [];

    foreach (['first', 'second'] as $name) {
        $this->artisan("shipkit:worktree {$name}")->assertSuccessful()->run();

        $id = (int) Process::run('printf %s '.escapeshellarg(worktreePath($name)).' | cksum')->output();
        $port = WorktreeCommand::FIRST_PORT + $id % 1000;
        $settings[] = $environment = File::get(worktreePath($name).'/.env');

        expect($environment)
            ->toContain("APP_URL=http://localhost:{$port}\n")
            ->toContain("SERVER_PORT={$port}\n")
            ->toContain("SESSION_COOKIE={$name}-{$id}-session\n")
            ->and(substr_count($environment, 'APP_URL='))->toBe(1);
    }

    expect($settings[0])->not->toBe($settings[1]);
});

it('warns when the worktree would share a cache or queue server with others', function (string $setting, bool $warns) {
    File::put('.env.example', "DB_CONNECTION=sqlite\n{$setting}\n");
    projectGit('commit -qam cache');
    projectGit('push -q origin main');

    $command = $this->artisan('shipkit:worktree orders-export');

    $warns
        ? $command->expectsOutputToContain('REDIS_PREFIX')
        : $command->doesntExpectOutputToContain('REDIS_PREFIX');

    $command->assertSuccessful();
})->with([
    'redis cache' => ['CACHE_STORE=redis', true],
    'redis queue' => ['QUEUE_CONNECTION="redis"', true],
    'memcached sessions' => ['SESSION_DRIVER=memcached', true],
    'a redis host nothing uses' => ["REDIS_HOST=127.0.0.1\nCACHE_STORE=database", false],
]);

it('lists the worktrees left idle with work in them, and keeps them', function () {
    $this->artisan('shipkit:worktree draft')->assertSuccessful()->run();
    $this->artisan('shipkit:worktree unshipped')->assertSuccessful()->run();
    $this->artisan('shipkit:worktree busy')->assertSuccessful()->run();
    File::put(worktreePath('draft').'/draft.txt', 'draft');
    File::put(worktreePath('busy').'/draft.txt', 'draft');
    commitIn('unshipped', 'export.txt');
    leaveIdle('draft');
    leaveIdle('unshipped');

    $this->artisan('shipkit:worktree next')
        ->expectsOutputToContain('draft has uncommitted changes')
        ->expectsOutputToContain('unshipped has commits that are not on main')
        ->doesntExpectOutputToContain('busy has')
        ->assertSuccessful()
        ->run();

    expect(is_dir(worktreePath('draft')))->toBeTrue()
        ->and(is_dir(worktreePath('unshipped')))->toBeTrue();
});

it('finishes the setup of a worktree that exists, and keeps its .env', function () {
    projectGit('worktree add -q -b photo .claude/worktrees/photo');
    File::put(worktreePath('photo').'/.env', "APP_KEY=mine\n");

    $this->artisan('shipkit:worktree photo')->assertSuccessful();

    expect(File::get(worktreePath('photo').'/.env'))->toBe("APP_KEY=mine\n");
    Process::assertRan(fn ($process) => $process->command === 'composer setup');
});

it('says how to finish when the setup fails', function () {
    Process::fake(['composer setup' => Process::result('', 'npm: command not found', 127)]);

    $this->artisan('shipkit:worktree orders-export')
        ->expectsOutputToContain('npm: command not found')
        ->expectsOutputToContain('its setup failed')
        ->assertFailed();
});

it('refuses a name that is not a plain folder name', function (string $name) {
    $this->artisan('shipkit:worktree', ['name' => $name])
        ->expectsOutputToContain('Name the worktree after the change')
        ->assertFailed();
})->with(['../outside', 'a b', '-f']);

it('names the npm package, so installing in a worktree does not rewrite the lock file after its folder', function () {
    $name = json_decode(File::get(base_path('package.json')), true)['name'] ?? null;

    expect($name)->not->toBeNull()
        ->and(json_decode(File::get(base_path('package-lock.json')), true)['name'])->toBe($name);
});

it('removes a worktree and its branch once its work is on the trunk', function () {
    $this->artisan('shipkit:worktree orders-export')->assertSuccessful()->run();
    commitIn('orders-export', 'export.txt');
    projectGit('push -q origin HEAD:main', '/.claude/worktrees/orders-export');

    $this->artisan('shipkit:worktree orders-export --remove')->assertSuccessful()->run();

    expect(is_dir(worktreePath('orders-export')))->toBeFalse()
        ->and(projectGit('branch --list orders-export'))->toBe('');
});

it('keeps a worktree that still holds work', function (Closure $work, string $message) {
    $this->artisan('shipkit:worktree orders-export')->assertSuccessful()->run();
    $work();

    $this->artisan('shipkit:worktree orders-export --remove')
        ->expectsOutputToContain($message)
        ->assertFailed()
        ->run();

    leaveIdle('orders-export');
    $this->artisan('shipkit:worktree another')->assertSuccessful()->run();

    expect(is_dir(worktreePath('orders-export')))->toBeTrue();
})->with([
    'uncommitted' => [fn () => File::put(worktreePath('orders-export').'/draft.txt', 'draft'), 'uncommitted changes'],
    'not shipped' => [fn () => commitIn('orders-export', 'export.txt'), 'commits that are not on main'],
]);

it('clears away finished worktrees it made, but not a recent one or one another tool made', function () {
    $this->artisan('shipkit:worktree finished')->assertSuccessful()->run();
    $this->artisan('shipkit:worktree recent')->assertSuccessful()->run();
    projectGit('worktree add -q -b other-tool .claude/worktrees/other-tool');
    leaveIdle('finished');
    leaveIdle('other-tool');

    $this->artisan('shipkit:worktree next')
        ->expectsOutputToContain('Removed the finished worktree finished')
        ->assertSuccessful()
        ->run();

    expect(is_dir(worktreePath('finished')))->toBeFalse()
        ->and(is_dir(worktreePath('recent')))->toBeTrue()
        ->and(is_dir(worktreePath('other-tool')))->toBeTrue();
});
