<?php

use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Process\FakeProcessResult;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\ExecutableFinder;

uses(TestCase::class);

const AUDIT_PARENT = '1111111aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

const AUDIT_COMMIT = '4a3821c0d5e1f2a3b4c5d6e7f8091a2b3c4d5e6f';

/**
 * @param  array<string, FakeProcessResult>  $overrides
 */
function fakeReviewAudit(int $ageMinutes = 90, int $statusCount = 1, array $overrides = []): void
{
    Process::fake([
        'git remote get-url origin' => Process::result("git@github.com:acme/cafe.git\n"),
        "git rev-parse --verify 'origin/main^{commit}'" => Process::result(AUDIT_COMMIT."\n"),
        "git show -s --format=%ct '".AUDIT_COMMIT."'" => Process::result((now()->getTimestamp() - $ageMinutes * 60)."\n"),
        'gh api repos/acme/cafe/commits/'.AUDIT_COMMIT.'/statuses --jq \'[.[] | select(.context == "shipkit/review")] | length\'' => Process::result("{$statusCount}\n"),
        "gh api --paginate 'repos/acme/cafe/commits/*/pulls' *" => Process::result(),
        "git rev-parse --verify '".AUDIT_COMMIT."^'" => Process::result(AUDIT_PARENT."\n"),
        ...$overrides,
    ]);
}

beforeEach(function () {
    Process::preventStrayProcesses();
    config(['shipkit.workflow.trunk' => 'main']);
    app()->instance(ExecutableFinder::class, new class extends ExecutableFinder
    {
        public function find(string $name, ?string $default = null, array $extraDirs = []): ?string
        {
            return $name === 'gh' ? '/usr/local/bin/gh' : $default;
        }
    });
});

it('passes when the commit has a shipkit/review status', function () {
    fakeReviewAudit(ageMinutes: 120, statusCount: 1);

    $this->artisan('shipkit:review-audit')
        ->expectsOutputToContain('has a shipkit/review status')
        ->assertSuccessful();
});

it('skips commits still within the grace window so in-flight reviews are not flagged', function () {
    fakeReviewAudit(ageMinutes: 10, statusCount: 0);

    $this->artisan('shipkit:review-audit')
        ->expectsOutputToContain('within the 45-minute grace window')
        ->assertSuccessful();

    Process::assertNotRan(fn ($process) => str_contains($process->command, '/statuses'));
});

it('fails and prints a backfill command when an older commit has no shipkit/review status', function () {
    fakeReviewAudit(ageMinutes: 90, statusCount: 0);

    expect(Artisan::call('shipkit:review-audit'))->toBe(1)
        ->and(Artisan::output())
        ->toContain('Commit 4a3821c on acme/cafe is 90 minutes old and has no shipkit/review status')
        ->toContain('php artisan shipkit:review '.AUDIT_PARENT.'..'.AUDIT_COMMIT.' --publish');
});

it('accepts the merge of a pull request only when a review comment names its last commit', function (string $comments, bool $passes) {
    $head = str_repeat('b', 40);

    fakeReviewAudit(ageMinutes: 90, statusCount: 0, overrides: [
        "gh api --paginate 'repos/acme/cafe/commits/*/pulls' *" => Process::result("42 {$head}\n"),
        "gh api --paginate 'repos/acme/cafe/issues/42/comments?per_page=100' *" => Process::result($comments),
    ]);

    expect(Artisan::call('shipkit:review-audit'))->toBe($passes ? 0 : 1);

    Process::assertRan(fn ($process) => str_contains($process->command, '/issues/42/comments')
        && str_contains($process->command, "<!-- shipkit:review head={$head} -->")
        && str_contains($process->command, 'IN("OWNER", "MEMBER", "COLLABORATOR")'));
})->with([
    'reviewed' => ["991\n", true],
    'not reviewed' => ['', false],
]);

it('audits an explicit commit ref and respects --grace=0', function () {
    fakeReviewAudit(ageMinutes: 2, statusCount: 0, overrides: [
        "git rev-parse --verify '".AUDIT_COMMIT."^{commit}'" => Process::result(AUDIT_COMMIT."\n"),
    ]);

    $this->artisan('shipkit:review-audit '.AUDIT_COMMIT.' --grace=0')
        ->expectsOutputToContain('has no shipkit/review status')
        ->assertFailed();
});

it('fails when GitHub cannot be reached or --grace is invalid', function (string $command, Closure $overrides, string $message) {
    fakeReviewAudit(ageMinutes: 90, statusCount: 1, overrides: $overrides());

    $this->artisan($command)
        ->expectsOutputToContain($message)
        ->assertFailed();
})->with([
    'gh api fails' => [
        'shipkit:review-audit',
        fn (): array => ['gh api repos/acme/cafe/commits/'.AUDIT_COMMIT.'/statuses --jq \'[.[] | select(.context == "shipkit/review")] | length\'' => Process::result('', 'HTTP 500', 1)],
        'Could not check shipkit/review status',
    ],
    'invalid grace' => [
        'shipkit:review-audit --grace=abc',
        fn (): array => [],
        '--grace must be a non-negative whole number',
    ],
]);
