<?php

use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Process;

uses(TestCase::class);

beforeEach(function () {
    Process::preventStrayProcesses();
    programsInstalled(['gh', 'claude']);
    config([
        'shipkit.workflow.trunk' => 'main',
        'shipkit.review.runner' => 'claude',
        'shipkit.review.fallback' => 'codex',
        'shipkit.review.codex.model' => null,
        'shipkit.review.codex.effort' => null,
    ]);
});

it('reviews a pull request by number and posts findings as a PR comment instead of a review issue', function () {
    $commentBody = null;

    fakeReview([
        ['severity' => 'fix-next', 'summary' => 'app/Models/Order.php: missing ensure method'],
    ], [
        "gh api repos/acme/cafe/pulls/42 --jq '{base: .base.sha, head: .head.sha}'" => Process::result((string) json_encode([
            'base' => REVIEW_BASE,
            'head' => REVIEW_END,
        ])),
        "git cat-file -e '".REVIEW_BASE."^{commit}'" => Process::result(),
        "git cat-file -e '".REVIEW_END."^{commit}'" => Process::result(),
        'gh api repos/acme/cafe/issues/42/comments *' => captureIssueBody($commentBody, "https://github.com/acme/cafe/pull/42#issuecomment-1\n"),
    ]);

    expect(Artisan::call('shipkit:review', ['--pr' => '42', '--publish' => true]))->toBe(0)
        ->and(Artisan::output())
        ->toContain('commented on pull request #42: https://github.com/acme/cafe/pull/42#issuecomment-1');

    expect($commentBody)
        ->toContain('pull request #42')
        ->toContain('app/Models/Order.php: missing ensure method')
        ->toContain('php artisan shipkit:review --pr=42 --publish');

    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'gh issue create'));
    Process::assertRan(fn ($process) => str_starts_with($process->command, 'gh api repos/acme/cafe/statuses/'.REVIEW_END.' -f state=success -f context=shipkit/review ')
        && str_contains($process->command, 'target_url=https://github.com/acme/cafe/pull/42#issuecomment-1'));
});

it('fetches fork pull request commits when missing locally and skips commenting when there are no actionable findings', function () {
    fakeReview([], [
        "gh api repos/acme/cafe/pulls/42 --jq '{base: .base.sha, head: .head.sha}'" => Process::result((string) json_encode([
            'base' => REVIEW_BASE,
            'head' => REVIEW_END,
        ])),
        "git cat-file -e '".REVIEW_BASE."^{commit}'" => Process::result('', '', 1),
        "git fetch --quiet origin '".REVIEW_BASE."'" => Process::result(),
        "git cat-file -e '".REVIEW_END."^{commit}'" => Process::result('', '', 1),
        "git fetch --quiet origin 'pull/42/head'" => Process::result(),
    ]);

    $this->artisan('shipkit:review --pr=42 --publish')->assertSuccessful();

    Process::assertRan("git fetch --quiet origin '".REVIEW_BASE."'");
    Process::assertRan("git fetch --quiet origin 'pull/42/head'");
    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'gh api repos/acme/cafe/issues/42/comments') || str_starts_with($process->command, 'gh issue create'));
    Process::assertRan(fn ($process) => str_starts_with($process->command, 'gh api repos/acme/cafe/statuses/'.REVIEW_END.' -f state=success -f context=shipkit/review '));
});

it('refuses invalid --pr values or combining --pr with a positional range', function (string $command, string $message) {
    fakeReview();

    $this->artisan($command)
        ->expectsOutputToContain($message)
        ->assertFailed();

    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'claude -p '));
})->with([
    'non-numeric pr' => ['shipkit:review --pr=abc', '--pr must be a pull request number'],
    'both range and pr' => ['shipkit:review abc1234..def5678 --pr=42', 'Pass either a commit range or --pr, not both'],
]);

it('finishes a pull request review, and says so, when a cloud session may not set the status', function () {
    $commentBody = null;

    fakeReview([], [
        "gh api repos/acme/cafe/pulls/42 --jq '{base: .base.sha, head: .head.sha}'" => Process::result((string) json_encode([
            'base' => REVIEW_BASE,
            'head' => REVIEW_END,
        ])),
        "git cat-file -e '".REVIEW_BASE."^{commit}'" => Process::result(),
        "git cat-file -e '".REVIEW_END."^{commit}'" => Process::result(),
        'gh api repos/acme/cafe/statuses/*' => Process::result('', 'HTTP 403', 1),
        'gh api repos/acme/cafe/issues/42/comments *' => captureIssueBody($commentBody, "https://github.com/acme/cafe/pull/42#issuecomment-1\n"),
    ]);

    expect(Artisan::call('shipkit:review', ['--pr' => '42', '--publish' => true]))->toBe(0)
        ->and(Artisan::output())->toContain('Could not set shipkit/review')->toContain('GitHub refused the shipkit/review status');

    expect($commentBody)->toContain('no findings')->toContain('<!-- shipkit:review head='.REVIEW_END.' -->');
});
