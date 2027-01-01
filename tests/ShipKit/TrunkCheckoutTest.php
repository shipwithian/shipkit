<?php

use App\Support\Ship\TrunkCheckout;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

uses(TestCase::class);

/**
 * A real repository on the trunk with a second worktree one commit ahead of it.
 *
 * @return array{root: string, commit: string}
 */
function trunkWithShippedWorktree(string $changedFile = 'app/Order.php'): array
{
    $root = (string) realpath(scratchDirectory('trunk'));
    $git = fn (string $arguments, string $path = '') => trim(Process::path($path ?: $root)->run("git -c user.name=Ada -c user.email=ada@example.com {$arguments}")->throw()->output());

    $git('init --quiet --initial-branch=main');
    File::put("{$root}/readme", 'first');
    $git('add -A');
    $git('commit --quiet -m first');
    $git('worktree add --quiet -b order-total worktrees/order-total');

    File::ensureDirectoryExists(dirname("{$root}/worktrees/order-total/{$changedFile}"));
    File::put("{$root}/worktrees/order-total/{$changedFile}", 'shipped');
    $git('add -A', "{$root}/worktrees/order-total");
    $git('commit --quiet -m second', "{$root}/worktrees/order-total");

    return ['root' => $root, 'commit' => $git('rev-parse HEAD', "{$root}/worktrees/order-total")];
}

function moveTrunkIn(string $root, string $commit): ?array
{
    $previous = (string) getcwd();
    chdir("{$root}/worktrees/order-total");

    try {
        return (new TrunkCheckout('main', []))->moveTo($commit);
    } finally {
        chdir($previous);
    }
}

it('moves the checkout of the trunk up to what was shipped', function () {
    ['root' => $root, 'commit' => $commit] = trunkWithShippedWorktree();

    expect(moveTrunkIn($root, $commit))->toBe(['path' => $root, 'notes' => []])
        ->and("{$root}/app/Order.php")->toBeFile();
});

it('leaves a checkout alone that has uncommitted changes or commits of its own', function (string $command) {
    ['root' => $root, 'commit' => $commit] = trunkWithShippedWorktree();
    Process::path($root)->run($command)->throw();
    $before = Process::path($root)->run('git rev-parse HEAD')->output();

    expect(moveTrunkIn($root, $commit))->toBeNull()
        ->and(File::exists("{$root}/app/Order.php") ? File::get("{$root}/app/Order.php") : '')->not->toBe('shipped')
        ->and(Process::path($root)->run('git rev-parse HEAD')->output())->toBe($before);
})->with([
    'uncommitted changes' => 'echo mine > readme',
    'an untracked file in the way' => 'mkdir -p app && echo mine > app/Order.php',
    'a commit of its own' => 'git -c user.name=Ada -c user.email=ada@example.com commit --quiet --allow-empty -m mine',
]);

it('says what the checkout needs when dependencies, migrations, or agent guidance changed', function (string $file, string $note) {
    ['root' => $root, 'commit' => $commit] = trunkWithShippedWorktree($file);

    expect(moveTrunkIn($root, $commit)['notes'] ?? [])->toHaveCount(1)
        ->sequence(fn ($actual) => $actual->toContain($note));
})->with([
    'a migration' => ['database/migrations/2027_01_01_000000_create_orders_table.php', 'php artisan migrate'],
    'guidance, in a project that cannot refresh it' => ['.ai/rules/js.md', 'php artisan boost:update'],
]);
