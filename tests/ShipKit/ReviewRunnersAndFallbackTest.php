<?php

use App\Support\Review\CodexReviewRunner;
use App\Support\Review\ReviewContract;
use App\Support\Review\ReviewRunner;
use App\Support\Review\ReviewRunners;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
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

it('runs Standards and Spec as two read-only codex exec calls when codex is configured', function () {
    config(['shipkit.review.runner' => 'codex']);
    programsInstalled(['gh', 'codex']);

    $standardsOutput = (string) json_encode([
        'findings' => [['severity' => 'fix-next', 'summary' => 'app/Models/Order.php: missing ensure method']],
        'report' => 'Standards report body.',
    ]);
    $specOutput = (string) json_encode([
        'findings' => [['severity' => 'note', 'summary' => 'app/Models/Order.php: matches spec']],
        'report' => 'Spec report body.',
    ]);

    fakeReview(overrides: [
        'codex exec *standards-output.json*' => Process::result($standardsOutput),
        'codex exec *spec-output.json*' => Process::result($specOutput),
    ]);

    expect(Artisan::call('shipkit:review'))->toBe(0)
        ->and(Artisan::output())
        ->toContain('## Standards')
        ->toContain('Standards report body.')
        ->toContain('## Spec')
        ->toContain('Spec report body.')
        ->toContain('1 fix-next, 1 note');

    Process::assertRan(fn ($process) => str_starts_with($process->command, 'codex exec ')
        && str_contains($process->command, '--ignore-user-config')
        && str_contains($process->command, '--ignore-rules')
        && str_contains($process->command, '--sandbox read-only')
        && str_contains($process->command, '--ephemeral')
        && str_contains($process->command, '--output-schema ')
        && str_contains($process->command, 'standards-output.json')
        && ! str_contains($process->command, '--model ')
        && str_contains((string) $process->input, '/diff.patch'));

    Process::assertRan(fn ($process) => str_starts_with($process->command, 'codex exec ')
        && str_contains($process->command, '--ignore-user-config')
        && str_contains($process->command, 'spec-output.json')
        && str_contains((string) $process->input, '/spec.md')
        && str_contains((string) $process->input, '#41'));

    Process::assertRan(fn ($process) => str_starts_with($process->command, 'codex exec ')
        && ! is_dir(reviewMaterialDirectory((string) $process->input)));
});

it('runs the Spec codex exec call against commit messages when no spec issue is referenced', function () {
    config(['shipkit.review.runner' => 'codex']);
    programsInstalled(['codex']);

    fakeReview(overrides: [
        'git log --format=%B '.REVIEW_BASE.'..'.REVIEW_END => Process::result("Tidy order formatting\n"),
        'codex exec *standards-output.json*' => Process::result((string) json_encode([
            'findings' => [],
            'report' => 'No standards issues.',
        ])),
        'codex exec *spec-output.json*' => Process::result((string) json_encode([
            'findings' => [],
            'report' => 'Matches commit messages.',
        ])),
    ]);

    expect(Artisan::call('shipkit:review'))->toBe(0)
        ->and(Artisan::output())
        ->toContain('No standards issues.')
        ->toContain('Matches commit messages.');

    Process::assertRanTimes(fn ($process) => str_starts_with($process->command, 'codex exec '), 2);
    Process::assertRan(fn ($process) => str_contains($process->command, 'spec-output.json')
        && str_contains((string) $process->input, '/commits.txt'));
});

it('stops the codex review, running nothing, when a reviewer brief is missing', function () {
    $agents = scratchDirectory('review-agents');
    File::put("{$agents}/shipkit-spec-reviewer.md", "---\nname: shipkit-spec-reviewer\n---\nThe spec brief.\n");
    Process::fake();

    $material = [
        'diff.patch' => 'storage/'.ReviewContract::MATERIAL_DIRECTORY.'/diff.patch',
        'commits.txt' => 'storage/'.ReviewContract::MATERIAL_DIRECTORY.'/commits.txt',
        'changed-files.txt' => 'storage/'.ReviewContract::MATERIAL_DIRECTORY.'/changed-files.txt',
    ];

    expect(fn () => (new CodexReviewRunner($agents))->review(REVIEW_BASE, REVIEW_END, null, $material, 60))
        ->toThrow(RuntimeException::class, '.ai/agents/shipkit-standards-reviewer.md is missing or empty');

    Process::assertNothingRan();
});

it('passes codex model and reasoning effort overrides only when configured', function () {
    config([
        'shipkit.review.runner' => 'codex',
        'shipkit.review.codex.model' => 'gpt-5.4',
        'shipkit.review.codex.effort' => 'medium',
    ]);
    programsInstalled(['codex']);

    fakeReview(overrides: [
        'git log --format=%B '.REVIEW_BASE.'..'.REVIEW_END => Process::result("Tidy order formatting\n"),
        'codex exec *' => Process::result((string) json_encode(['findings' => [], 'report' => 'Clean.'])),
    ]);

    $this->artisan('shipkit:review')->assertSuccessful();

    Process::assertRan(fn ($process) => str_starts_with($process->command, 'codex exec ')
        && str_contains($process->command, "--model 'gpt-5.4'")
        && str_contains($process->command, "-c 'model_reasoning_effort=\"medium\"'"));
});

it('fails when codex is configured but not installed', function () {
    config(['shipkit.review.runner' => 'codex']);
    programsInstalled(['claude', 'gh']);
    fakeReview();

    $this->artisan('shipkit:review')
        ->expectsOutputToContain('codex is not installed')
        ->assertFailed();
});

it('refuses unsupported review runners including antigravity with clear guidance', function (string $runner, string $message) {
    config(['shipkit.review.runner' => $runner]);
    fakeReview();

    $this->artisan('shipkit:review')
        ->expectsOutputToContain($message)
        ->assertFailed();
})->with([
    'antigravity' => ['antigravity', 'Use one of: claude, codex.'],
    'unknown' => ['mystery', 'Unsupported shipkit.review.runner'],
]);

it('publishes nothing when a codex axis returns no result, and reports the ERROR line instead of the banner', function () {
    config(['shipkit.review.runner' => 'codex']);
    programsInstalled(['gh', 'codex']);

    $codexStderr = implode("\n", [
        'OpenAI Codex v0.160.1',
        '--------',
        'workdir: /tmp/shipkit',
        'model: gpt-6.2-sol',
        '--------',
        '2026-12-10T11:46:57.705422Z ERROR rmcp::transport::worker: worker quit with fatal',
        'ERROR: {"type":"error","status":400,"error":{"type":"invalid_request_error","message":"The \'gpt-6.2-sol\' model is not supported when using Codex with a ChatGPT account."}}',
    ]);

    fakeReview(overrides: [
        'codex exec *standards-output.json*' => Process::result('', $codexStderr, 1),
        'codex exec *spec-output.json*' => Process::result((string) json_encode(['findings' => [], 'report' => 'OK.'])),
    ]);

    expect(Artisan::call('shipkit:review', ['--publish' => true]))->toBe(1)
        ->and(Artisan::output())
        ->toContain('The Standards reviewer gave no result')
        ->toContain("The 'gpt-6.2-sol' model is not supported when using Codex with a ChatGPT account.")
        ->not->toContain('OpenAI Codex v0.160.1');

    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'gh issue create') || str_contains($process->command, '/statuses/'));
});

it('tries claude first and falls back to codex with an explicit warning when claude fails at runtime', function () {
    programsInstalled(['gh', 'claude', 'codex']);

    fakeReview(overrides: [
        'claude -p *' => Process::result('', "You've hit your 5-hour limit", 1),
        'codex exec *standards-output.json*' => Process::result((string) json_encode([
            'findings' => [],
            'report' => 'Standards clean.',
        ])),
        'codex exec *spec-output.json*' => Process::result((string) json_encode([
            'findings' => [],
            'report' => 'Spec clean.',
        ])),
    ]);

    expect(Artisan::call('shipkit:review', ['--publish' => true]))->toBe(0)
        ->and(Artisan::output())
        ->toContain('Claude Code failed')
        ->toContain("You've hit your 5-hour limit")
        ->toContain('falling back to Codex')
        ->toContain('(via Codex)');

    Process::assertRan(fn ($process) => str_starts_with($process->command, 'claude -p '));
    Process::assertRanTimes(fn ($process) => str_starts_with($process->command, 'codex exec '), 2);
    Process::assertRan(fn ($process) => str_starts_with($process->command, 'gh api repos/acme/cafe/statuses/'.REVIEW_END.' -f state=success '));
});

it('goes straight to the fallback until the limit the primary hit should be over', function (string $failure, int $minutesLater, int $claudeRuns) {
    programsInstalled(['gh', 'claude', 'codex']);
    fakeReview(overrides: [
        'claude -p *' => Process::result('', $failure, 1),
        'codex exec *' => Process::result((string) json_encode(['findings' => [], 'report' => 'Clean.'])),
    ]);

    Artisan::call('shipkit:review');
    $this->travel($minutesLater)->minutes();

    expect(Artisan::call('shipkit:review'))->toBe(0)
        ->and(Artisan::output())->toContain('(via Codex)');

    Process::assertRanTimes(fn ($process) => str_starts_with($process->command, 'claude -p '), $claudeRuns);
})->with([
    'soon after the limit' => ["You've hit your 5-hour limit", 30, 1],
    'over an hour later' => ["You've hit your usage limit.", 61, 2],
    'after another failure' => ['Connection refused', 30, 2],
    'before the time the message gives' => ['You\'ve hit your usage limit. Try again or try again at '.now()->addDays(8)->format('M jS, Y g:i A').'.', 7 * 24 * 60, 1],
    'after the time the message gives' => ['You\'ve hit your usage limit, try again at '.now()->addDays(8)->format('M jS, Y g:i A').'.', 9 * 24 * 60, 2],
]);

it('still tries a runner that hit its limit when the others fail', function () {
    programsInstalled(['gh', 'claude', 'codex']);
    fakeReview(overrides: [
        'claude -p *' => Process::sequence([Process::result('', "You've hit your limit", 1), reviewerFinds([])]),
        'codex exec *' => Process::result('', 'ERROR: offline', 1),
    ]);

    expect(Artisan::call('shipkit:review'))->toBe(1)
        ->and(Artisan::call('shipkit:review'))->toBe(0);
});

it('warns and runs the fallback runner when the primary runner binary is not installed', function () {
    programsInstalled(['gh', 'codex']);

    fakeReview(overrides: [
        'codex exec *standards-output.json*' => Process::result((string) json_encode(['findings' => [], 'report' => 'Standards OK.'])),
        'codex exec *spec-output.json*' => Process::result((string) json_encode(['findings' => [], 'report' => 'Spec OK.'])),
    ]);

    expect(Artisan::call('shipkit:review'))->toBe(0)
        ->and(Artisan::output())
        ->toContain('Claude Code (claude) is not installed; falling back to Codex.')
        ->toContain('(via Codex)');

    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'claude -p '));
    Process::assertRanTimes(fn ($process) => str_starts_with($process->command, 'codex exec '), 2);
});

it('publishes nothing when both primary and fallback runners fail', function () {
    programsInstalled(['gh', 'claude', 'codex']);

    fakeReview(overrides: [
        'claude -p *' => Process::result('', "You've hit your 5-hour limit", 1),
        'codex exec *' => Process::result('', 'ERROR: {"error":{"message":"Quota exceeded"}}', 1),
    ]);

    expect(Artisan::call('shipkit:review', ['--publish' => true]))->toBe(1)
        ->and(Artisan::output())
        ->toContain('Every configured review runner failed.')
        ->toContain('Claude Code:')
        ->toContain('Codex:');

    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'gh issue create') || str_contains($process->command, '/statuses/'));
});

it('does not fall back when shipkit.review.fallback is disabled', function (mixed $fallback) {
    config(['shipkit.review.fallback' => $fallback]);
    programsInstalled(['gh', 'claude', 'codex']);

    fakeReview(overrides: [
        'claude -p *' => Process::result('', 'Error: usage limit reached', 1),
    ]);

    expect(Artisan::call('shipkit:review'))->toBe(1)
        ->and(Artisan::output())
        ->not->toContain('falling back');

    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'codex exec '));
})->with([
    'null' => [null],
    'none' => ['none'],
]);

it('deduplicates when fallback matches the primary runner and refuses unsupported fallbacks', function () {
    config([
        'shipkit.review.runner' => 'codex',
        'shipkit.review.fallback' => 'codex',
    ]);
    programsInstalled(['codex']);

    fakeReview(overrides: [
        'codex exec *' => Process::result('', 'ERROR: {"error":{"message":"Outage"}}', 1),
    ]);

    expect(Artisan::call('shipkit:review'))->toBe(1)
        ->and(Artisan::output())
        ->not->toContain('falling back');

    Process::assertRanTimes(fn ($process) => str_starts_with($process->command, 'codex exec '), 2);

    config(['shipkit.review.fallback' => 'antigravity']);

    $this->artisan('shipkit:review')
        ->expectsOutputToContain('shipkit.review.fallback is set to `antigravity`, which is not supported yet')
        ->assertFailed();
});

it('defaults to codex primary with claude fallback in config/shipkit.php', function () {
    $shipped = require base_path('config/shipkit.php');
    config(['shipkit.review' => $shipped['review']]);

    $names = array_map(
        fn (ReviewRunner $runner): string => $runner->name(),
        app(ReviewRunners::class)->chain(),
    );

    expect($names)->toBe(['codex', 'claude']);
});

it('pins codex reviews to gpt-6-luna at medium effort by default in config/shipkit.php', function () {
    $shipped = require base_path('config/shipkit.php');
    config(['shipkit.review' => $shipped['review']]);
    programsInstalled(['codex']);

    fakeReview(overrides: [
        'git log --format=%B '.REVIEW_BASE.'..'.REVIEW_END => Process::result("Tidy order formatting\n"),
        'codex exec *' => Process::result((string) json_encode(['findings' => [], 'report' => 'Clean.'])),
    ]);

    $this->artisan('shipkit:review')->assertSuccessful();

    expect($shipped['review']['codex'])->toBe([
        'model' => 'gpt-6-luna',
        'effort' => 'medium',
    ]);

    Process::assertRan(fn ($process) => str_starts_with($process->command, 'codex exec ')
        && str_contains($process->command, "--model 'gpt-6-luna'")
        && str_contains($process->command, "-c 'model_reasoning_effort=\"medium\"'"));
});
