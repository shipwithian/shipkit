<?php

use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

uses(TestCase::class);

afterEach(function () {
    if (str_starts_with(base_path(), sys_get_temp_dir().'/shipkit-doctor-')) {
        File::deleteDirectory(base_path());
    }
});

beforeEach(function () {
    Process::preventStrayProcesses();
    doctorInScratchProject(['codex']);
    ghInstalled(true);
    config([
        'shipkit.workflow.trunk' => 'main',
        'shipkit.workflow.require_approval' => false,
        'shipkit.workflow.approvals' => 1,
        'shipkit.workflow.approval_bypass_actors' => [],
        'shipkit.review.runner' => 'claude',
        'shipkit.review.fallback' => 'codex',
        'shipkit.ship.review' => 'now',
    ]);
});

it('warns about a review issue left open too long, without failing', function (int $daysOld, bool $warns, array $assignees, string $expected) {
    fakeGitHub(['gh issue list *' => Process::result((string) json_encode([
        ['number' => 90, 'createdAt' => now()->subDays($daysOld)->toIso8601String(), 'assignees' => $assignees],
    ]))]);

    $command = $this->artisan('shipkit:doctor');
    $warns
        ? $command->expectsOutputToContain($expected)
        : $command->doesntExpectOutputToContain('Review issue #90');
    $command->assertSuccessful()->run();

    Process::assertRan("gh issue list --repo 'acme/cafe' --label 'review' --state open --json number,createdAt,assignees");
})->with([
    'five days unassigned' => [5, true, [], 'Review issue #90 has been open for 5 days'],
    'five days assigned' => [5, true, [['login' => 'alice']], 'Review issue #90 (assigned to @alice) has been open for 5 days'],
    'one day' => [1, false, [['login' => 'alice']], ''],
]);

it('never looks for stale review issues when review_issue_days is 0', function () {
    fakeGitHub();
    config(['shipkit.ship.review_issue_days' => 0]);

    $this->artisan('shipkit:doctor')->assertSuccessful();

    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'gh issue list'));
});

it('checks codex instead of claude when codex is the configured review runner', function () {
    config(['shipkit.review.runner' => 'codex']);
    ghInstalled(true, claude: false, codex: true);
    fakeGitHub();

    $this->artisan('shipkit:doctor')->assertSuccessful();
});

it('fails when codex is configured as the review runner but not installed', function () {
    config(['shipkit.review.runner' => 'codex']);
    ghInstalled(true, claude: true, codex: false);
    fakeGitHub();

    $this->artisan('shipkit:doctor')
        ->expectsOutputToContain('Install Codex from https://developers.openai.com/codex')
        ->assertFailed();
});

it('fails with guidance when an unsupported review runner like antigravity is configured', function () {
    config(['shipkit.review.runner' => 'antigravity']);
    fakeGitHub();

    $this->artisan('shipkit:doctor')
        ->expectsOutputToContain('not supported yet')
        ->assertFailed();
});

it('checks the team API key secret instead of a local runner binary when reviews run in CI', function (string $runner, string $secret, bool $hasSecret) {
    config([
        'shipkit.ship.review' => 'ci',
        'shipkit.review.runner' => $runner,
    ]);
    ghInstalled(true, claude: false, codex: false);
    fakeGitHub([
        "gh secret list --repo 'acme/cafe' --json name --jq '.[].name'" => Process::result(
            "LARAVEL_CLOUD_DEPLOY_HOOK\n".($hasSecret ? "{$secret}\n" : ''),
        ),
    ]);

    $command = $this->artisan('shipkit:doctor');

    if ($hasSecret) {
        $command->assertSuccessful()->run();
    } else {
        $command->expectsOutputToContain("has no {$secret} secret")
            ->assertFailed()
            ->run();
    }
})->with([
    'claude with secret' => ['claude', 'ANTHROPIC_API_KEY', true],
    'claude missing secret' => ['claude', 'ANTHROPIC_API_KEY or OPENAI_API_KEY', false],
    'codex with secret' => ['codex', 'OPENAI_API_KEY', true],
    'codex missing secret' => ['codex', 'OPENAI_API_KEY', false],
]);

it('warns without failing in CI review mode when only the fallback API key secret is configured', function () {
    config([
        'shipkit.ship.review' => 'ci',
        'shipkit.review.runner' => 'claude',
        'shipkit.review.fallback' => 'codex',
    ]);
    ghInstalled(true, claude: false, codex: false);
    fakeGitHub([
        "gh secret list --repo 'acme/cafe' --json name --jq '.[].name'" => Process::result("LARAVEL_CLOUD_DEPLOY_HOOK\nOPENAI_API_KEY\n"),
    ]);

    $this->artisan('shipkit:doctor')
        ->expectsOutputToContain('has no ANTHROPIC_API_KEY secret; CI reviews will fall back to Codex')
        ->assertSuccessful();
});

it('warns without failing when origin/main is past the grace window and lacks a shipkit/review status', function (bool $reviewed) {
    $sha = '4a3821c0d5e1f2a3b4c5d6e7f8091a2b3c4d5e6f';
    fakeGitHub([
        'git rev-parse --verify *' => Process::result("{$sha}\n"),
        "git show -s --format=%ct '{$sha}'" => Process::result((now()->getTimestamp() - 90 * 60)."\n"),
        "gh api repos/acme/cafe/commits/{$sha}/statuses --jq '[.[] | select(.context == \"shipkit/review\")] | length'" => Process::result($reviewed ? "1\n" : "0\n"),
    ]);

    $command = $this->artisan('shipkit:doctor');
    $reviewed
        ? $command->doesntExpectOutputToContain('has no shipkit/review status')
        : $command->expectsOutputToContain('The tip of origin/main (4a3821c) is 90 minutes old and has no shipkit/review status');
    $command->assertSuccessful()->run();
})->with([
    'unreviewed' => [false],
    'reviewed' => [true],
]);

it('requires pull request approval and status checks on the trunk ruleset when require_approval is true', function () {
    $bypass = [['actor_id' => 5, 'actor_type' => 'RepositoryRole', 'bypass_mode' => 'always']];

    config([
        'shipkit.workflow.require_approval' => true,
        'shipkit.workflow.approvals' => 2,
        'shipkit.workflow.approval_bypass_actors' => $bypass,
    ]);

    fakeGitHub([
        'gh api repos/acme/cafe/rules/branches/main' => Process::result((string) json_encode([
            ['type' => 'deletion'],
            ['type' => 'non_fast_forward'],
        ])),
        TRUNK_RULESET_ID_LOOKUP => Process::result("\n"),
        TRUNK_RULESET_CREATE => Process::result(),
    ]);

    $this->artisan('shipkit:doctor --fix --force --no-interaction')->assertSuccessful();

    Process::assertRan(function ($process) use ($bypass): bool {
        if ($process->command !== TRUNK_RULESET_CREATE) {
            return false;
        }

        $payload = json_decode((string) $process->input, true);

        return is_array($payload)
            && $payload['bypass_actors'] === $bypass
            && array_column($payload['rules'], 'type') === ['deletion', 'non_fast_forward', 'pull_request', 'required_status_checks']
            && $payload['rules'][2]['parameters']['required_approving_review_count'] === 2
            && array_column($payload['rules'][3]['parameters']['required_status_checks'], 'context') === ['ci', 'browser', 'flags-on', 'concurrency (pgsql)'];
    });
});

it('verifies the approval count and required CI status checks when require_approval is true', function (array $rules, bool $passes) {
    config([
        'shipkit.workflow.require_approval' => true,
        'shipkit.workflow.approvals' => 2,
    ]);
    fakeGitHub([
        'gh api repos/acme/cafe/rules/branches/main' => Process::result((string) json_encode($rules)),
    ]);

    $command = $this->artisan('shipkit:doctor');
    $passes ? $command->assertSuccessful()->run() : $command->assertFailed()->run();
})->with([
    'all rules met' => [[
        ['type' => 'deletion'],
        ['type' => 'non_fast_forward'],
        ['type' => 'pull_request', 'parameters' => ['required_approving_review_count' => 2]],
        ['type' => 'required_status_checks', 'parameters' => ['required_status_checks' => [
            ['context' => 'ci'],
            ['context' => 'browser'],
            ['context' => 'flags-on'],
            ['context' => 'concurrency (pgsql)'],
        ]]],
    ], true],
    'too few approvals' => [[
        ['type' => 'deletion'],
        ['type' => 'non_fast_forward'],
        ['type' => 'pull_request', 'parameters' => ['required_approving_review_count' => 1]],
        ['type' => 'required_status_checks', 'parameters' => ['required_status_checks' => [
            ['context' => 'ci'],
            ['context' => 'browser'],
            ['context' => 'flags-on'],
            ['context' => 'concurrency (pgsql)'],
        ]]],
    ], false],
    'missing browser check' => [[
        ['type' => 'deletion'],
        ['type' => 'non_fast_forward'],
        ['type' => 'pull_request', 'parameters' => ['required_approving_review_count' => 2]],
        ['type' => 'required_status_checks', 'parameters' => ['required_status_checks' => [
            ['context' => 'ci'],
            ['context' => 'flags-on'],
            ['context' => 'concurrency (pgsql)'],
        ]]],
    ], false],
    'missing concurrency check' => [[
        ['type' => 'deletion'],
        ['type' => 'non_fast_forward'],
        ['type' => 'pull_request', 'parameters' => ['required_approving_review_count' => 2]],
        ['type' => 'required_status_checks', 'parameters' => ['required_status_checks' => [
            ['context' => 'ci'],
            ['context' => 'browser'],
            ['context' => 'flags-on'],
        ]]],
    ], false],
]);
