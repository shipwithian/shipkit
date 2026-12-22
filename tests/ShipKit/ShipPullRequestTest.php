<?php

use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;

uses(TestCase::class);

beforeEach(function () {
    Process::preventStrayProcesses();
    config([
        'shipkit.workflow.trunk' => 'main',
        'shipkit.workflow.require_approval' => false,
        'shipkit.workflow.pull_requests' => false,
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

it('pushes a topic branch, opens a pull request, and runs a PR review when the project works through them', function (string $setting) {
    Sleep::fake();
    config([$setting => true]);
    fakeShip([
        'git rev-parse --abbrev-ref HEAD' => Process::result("feat/order-total\n"),
        "git push --quiet --force-with-lease -u origin 'feat/order-total'" => Process::result(),
        "gh api 'repos/acme/cafe/pulls?state=open&base=main&head=acme%3Afeat%2Forder-total'" => Process::result('[]'),
        "git log --reverse --format=%s 'origin/main..HEAD'" => Process::result("Add the order total\n"),
        "git log --reverse --format=%B 'origin/main..HEAD'" => Process::result("Add the order total\n\nCloses #41\n"),
        "gh api repos/acme/cafe/pulls -f 'title=Add the order total' -f 'head=feat/order-total' -f 'base=main' -f 'body=Add the order total\n\nCloses #41'" => Process::result((string) json_encode(['number' => 42, 'html_url' => 'https://github.com/acme/cafe/pull/42'])),
        'gh api repos/acme/cafe/pulls/42 --jq .head.sha' => Process::sequence()->push(SHIP_BASE."\n")->push(SHIP_END."\n"),
        "gh api repos/acme/cafe/pulls/42 --jq '{base: .base.sha, head: .head.sha}'" => Process::result((string) json_encode([
            'base' => SHIP_BASE,
            'head' => SHIP_END,
        ])),
        "git cat-file -e '".SHIP_BASE."^{commit}'" => Process::result(),
        "git cat-file -e '".SHIP_END."^{commit}'" => Process::result(),
    ]);

    expect(Artisan::call('shipkit:ship'))->toBe(0)
        ->and(Artisan::output())
        ->toContain('Pushed 2 commits to `feat/order-total` and opened pull request #42: https://github.com/acme/cafe/pull/42');

    Process::assertRan("git push --quiet --force-with-lease -u origin 'feat/order-total'");
    Process::assertRan("gh api repos/acme/cafe/pulls -f 'title=Add the order total' -f 'head=feat/order-total' -f 'base=main' -f 'body=Add the order total\n\nCloses #41'");
    Process::assertNotRan("git push --quiet origin 'HEAD:main'");
    Sleep::assertSleptTimes(1);
})->with(['shipkit.workflow.require_approval', 'shipkit.workflow.pull_requests']);

it('reuses an existing open pull request when shipping a topic branch with --pr --review=later', function () {
    fakeShip([
        'git rev-parse --abbrev-ref HEAD' => Process::result("feat/order-total\n"),
        "git push --quiet --force-with-lease -u origin 'feat/order-total'" => Process::result(),
        "gh api 'repos/acme/cafe/pulls?state=open&base=main&head=acme%3Afeat%2Forder-total'" => Process::result((string) json_encode([[
            'number' => 42,
            'html_url' => 'https://github.com/acme/cafe/pull/42',
        ]])),
    ]);

    expect(Artisan::call('shipkit:ship', ['--pr' => true, '--review' => 'later']))->toBe(0)
        ->and(Artisan::output())
        ->toContain('updated pull request #42: https://github.com/acme/cafe/pull/42')
        ->toContain('php artisan shipkit:review --pr=42 --publish');

    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'gh api repos/acme/cafe/pulls -f '));
    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'claude -p '));
});

it('leaves pull request review to GitHub Actions when shipkit.ship.review is ci', function () {
    config(['shipkit.ship.review' => 'ci']);
    shipWithout('claude', 'codex');
    fakeShip([
        'git rev-parse --abbrev-ref HEAD' => Process::result("feat/order-total\n"),
        "gh secret list --repo 'acme/cafe' --json name --jq '.[].name'" => Process::result("ANTHROPIC_API_KEY\n"),
        "git push --quiet --force-with-lease -u origin 'feat/order-total'" => Process::result(),
        "gh api 'repos/acme/cafe/pulls?state=open&base=main&head=acme%3Afeat%2Forder-total'" => Process::result((string) json_encode([[
            'number' => 42,
            'html_url' => 'https://github.com/acme/cafe/pull/42',
        ]])),
    ]);

    expect(Artisan::call('shipkit:ship', ['--pr' => true]))->toBe(0)
        ->and(Artisan::output())
        ->toContain('updated pull request #42: https://github.com/acme/cafe/pull/42')
        ->toContain('The pull request review will run in GitHub Actions.')
        ->not->toContain('php artisan shipkit:review --pr=42');

    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'claude -p '));
    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'codex exec '));
});

it('opens the pull request in a cloud session, where gh auth status rejects a token that REST accepts', function () {
    fakeShip([
        'git rev-parse --abbrev-ref HEAD' => Process::result("feat/order-total\n"),
        'gh auth status' => Process::result('', 'The token in GH_TOKEN is invalid.', 1),
        'gh api repos/acme/cafe --jq .default_branch' => Process::result("main\n"),
        "git push --quiet --force-with-lease -u origin 'feat/order-total'" => Process::result(),
        "gh api 'repos/acme/cafe/pulls?state=open&base=main&head=acme%3Afeat%2Forder-total'" => Process::result((string) json_encode([[
            'number' => 42,
            'html_url' => 'https://github.com/acme/cafe/pull/42',
        ]])),
    ]);

    $this->artisan('shipkit:ship --pr --review=later')->assertSuccessful();
});

it('pushes a branch GitHub does not have yet, although a stale tracking ref says it does', function () {
    $pruned = false;

    fakeShip([
        'git rev-parse --abbrev-ref HEAD' => Process::result("feat/order-total\n"),
        'git remote prune origin' => function () use (&$pruned) {
            $pruned = true;

            return Process::result();
        },
        "git push --quiet --force-with-lease -u origin 'feat/order-total'" => function () use (&$pruned) {
            return $pruned ? Process::result() : Process::result('', '! [rejected] (stale info)', 1);
        },
        "gh api 'repos/acme/cafe/pulls?state=open&base=main&head=acme%3Afeat%2Forder-total'" => Process::result((string) json_encode([[
            'number' => 42,
            'html_url' => 'https://github.com/acme/cafe/pull/42',
        ]])),
    ]);

    $this->artisan('shipkit:ship --pr --review=later')->assertSuccessful();
});

it('works through pull requests by default only in a cloud session, unless the project says otherwise', function (?string $cloud, ?string $setting, bool $expected) {
    $set = function (string $name, ?string $value): void {
        unset($_SERVER[$name], $_ENV[$name]);
        putenv($value === null ? $name : "{$name}={$value}");
    };
    $before = ['CLAUDE_CODE_REMOTE' => env('CLAUDE_CODE_REMOTE'), 'SHIPKIT_PULL_REQUESTS' => env('SHIPKIT_PULL_REQUESTS')];

    try {
        $set('CLAUDE_CODE_REMOTE', $cloud);
        $set('SHIPKIT_PULL_REQUESTS', $setting);

        expect((require config_path('shipkit.php'))['workflow']['pull_requests'])->toBe($expected);
    } finally {
        foreach ($before as $name => $value) {
            $set($name, is_bool($value) ? var_export($value, true) : $value);
        }
    }
})->with([
    'a computer' => [null, null, false],
    'a cloud session' => ['true', null, true],
    'a cloud session, turned off' => ['true', 'false', false],
    'a computer, turned on' => [null, 'true', true],
]);
