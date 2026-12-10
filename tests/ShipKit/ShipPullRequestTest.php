<?php

use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Process;

uses(TestCase::class);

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

it('leaves pull request review to GitHub Actions when shipkit.ship.review is ci', function () {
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
