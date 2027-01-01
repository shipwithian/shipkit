<?php

use App\Support\Review\ReviewContract;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Process\FakeProcessResult;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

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

it('reviews the unpushed commits against their spec and prints the result, publishing nothing', function () {
    fakeReview([['severity' => 'fix-next', 'summary' => 'app/Models/Order.php: the total is not a named method']]);

    $this->artisan('shipkit:review')
        ->expectsOutputToContain('The review.')
        ->expectsOutputToContain('1 fix-next')
        ->assertSuccessful();

    Process::assertRan(fn ($process) => str_starts_with($process->command, 'claude -p ')
        && str_contains($process->command, REVIEW_BASE.'..'.REVIEW_END)
        && str_contains($process->command, '#41')
        && str_contains($process->command, '--permission-mode dontAsk')
        && str_contains($process->command, '--json-schema')
        && str_contains($process->command, '"additionalProperties":false'));
    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'gh issue create'));
});

it('gives the reviewer ten minutes', function () {
    fakeReview();

    $this->artisan('shipkit:review')->assertSuccessful();

    Process::assertRan(fn ($process) => str_starts_with($process->command, 'claude -p ') && $process->timeout === 600);
});

it('reviews the range it is given without fetching', function () {
    fakeReview(overrides: [
        "git rev-parse --verify 'abc1234^{commit}'" => Process::result(REVIEW_BASE."\n"),
        "git rev-parse --verify 'def5678^{commit}'" => Process::result(REVIEW_END."\n"),
    ]);

    $this->artisan('shipkit:review abc1234..def5678')->assertSuccessful();

    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'git fetch'));
});

it('reviews against the ticket a commit refers to, not the review issue another fixes', function () {
    fakeReview(overrides: [
        'git log --format=%B '.REVIEW_BASE.'..'.REVIEW_END => Process::result("Name the order total\n\nFixes #90\n\nAdd the order total\n\nRefs #41\n"),
    ]);

    $this->artisan('shipkit:review')->assertSuccessful();

    Process::assertRan(fn ($process) => str_starts_with($process->command, "gh issue view '41'"));
    Process::assertNotRan(fn ($process) => str_starts_with($process->command, "gh issue view '90'"));
});

it('refuses a range whose start is not an ancestor of its end, whose diff would run backwards', function () {
    fakeReview(overrides: [
        "git rev-parse --verify 'abc1234^{commit}'" => Process::result(REVIEW_BASE."\n"),
        "git rev-parse --verify 'def5678^{commit}'" => Process::result(REVIEW_END."\n"),
        'git merge-base --is-ancestor '.REVIEW_BASE.' '.REVIEW_END => Process::result('', '', 1),
    ]);

    $this->artisan('shipkit:review abc1234..def5678')
        ->expectsOutputToContain('abc1234 is not an ancestor of def5678')
        ->assertFailed();

    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'claude -p '));
});

it('reviews against the issue it is given', function () {
    fakeReview(overrides: [
        "gh issue view '7' --json title,body,comments" => fakeIssueSpec('another spec', 'Body of #7.'),
    ]);

    $this->artisan('shipkit:review --issue=7')->assertSuccessful();

    Process::assertRan(fn ($process) => str_starts_with($process->command, 'claude -p ') && str_contains($process->command, '#7'));
});

it('fetches the spec issue as JSON so non-TTY gh calls populate spec.md with title, body, and comments', function () {
    $specContents = null;

    fakeReview(overrides: [
        "gh issue view '41' --json title,body,comments" => fakeIssueSpec(
            'Order total spec',
            'Add an Order::total() method.',
            [['author' => ['login' => 'alice'], 'body' => 'Also cover zero-line orders.']],
        ),
        'claude -p *' => function ($process) use (&$specContents) {
            $specContents = (string) file_get_contents(reviewMaterialDirectory($process->command).'/spec.md');

            return reviewerFinds([]);
        },
    ]);

    $this->artisan('shipkit:review')->assertSuccessful();

    expect($specContents)
        ->toContain('# #41: Order total spec')
        ->toContain('Add an Order::total() method.')
        ->toContain('## Comments')
        ->toContain('**@alice:**')
        ->toContain('Also cover zero-line orders.');
});

it('writes the unreadable fallback to spec.md and warns when gh issue view fails or returns invalid JSON', function (Closure $ghResult, string $expectedReason) {
    $specContents = null;

    fakeReview(overrides: [
        "gh issue view '41' --json title,body,comments" => $ghResult(),
        'claude -p *' => function ($process) use (&$specContents) {
            $specContents = (string) file_get_contents(reviewMaterialDirectory($process->command).'/spec.md');

            return reviewerFinds([]);
        },
    ]);

    expect(Artisan::call('shipkit:review'))->toBe(0)
        ->and(Artisan::output())
        ->toContain("Spec issue #41 could not be read ({$expectedReason}); this review checked commit messages instead of the spec.");

    expect($specContents)->toBe("Issue #41 could not be read.\n");
})->with([
    'gh fails' => [
        fn (): FakeProcessResult => Process::result('', "GraphQL: Could not resolve to an Issue\nmore details", 1),
        'GraphQL: Could not resolve to an Issue',
    ],
    'invalid json' => [
        fn (): FakeProcessResult => Process::result('not json'),
        'gh returned unexpected JSON',
    ],
]);

it('refuses a range with no commits, or one it cannot read', function (string $arguments, Closure $overrides, string $message) {
    fakeReview(overrides: $overrides());

    $this->artisan("shipkit:review {$arguments}")
        ->expectsOutputToContain($message)
        ->assertFailed();

    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'claude -p '));
})->with([
    'nothing unpushed' => ['', fn (): array => ['git rev-list --count '.REVIEW_BASE.'..'.REVIEW_END => Process::result("0\n")], 'no commits to review'],
    'not a range' => ['abc1234', fn (): array => [], 'The range takes the form'],
    'a three-dot range' => ['abc1234...def5678', fn (): array => [], 'The range takes the form'],
    'an unknown commit' => ['zzz..HEAD', fn (): array => ["git rev-parse --verify 'zzz^{commit}'" => Process::result('', 'fatal: Needed a single revision', 128)], 'Needed a single revision'],
]);

it('says what is missing when no reviewer is installed', function () {
    programsInstalled(['gh']);
    fakeReview();

    $this->artisan('shipkit:review')
        ->expectsOutputToContain('None of the configured review runners (claude, codex) are installed')
        ->assertFailed();
});

it('tells the agent to fix what must be fixed first, and only then', function (string $severity, bool $urges) {
    fakeReview([['severity' => $severity, 'summary' => 'tests/Feature/OrderTest.php: the invariant test was deleted']]);

    expect(Artisan::call('shipkit:review'))->toBe(0);

    $urges
        ? expect(Artisan::output())->toContain('Fix the fix-first findings now')
        : expect(Artisan::output())->not->toContain('Fix the fix-first findings now');
})->with([
    'fix-first' => ['fix-first', true],
    'fix-next' => ['fix-next', false],
]);

it('fails when the reviewer gives no result', function () {
    fakeReview(overrides: ['claude -p *' => Process::result('', 'Error: usage limit reached', 1)]);

    $this->artisan('shipkit:review')
        ->expectsOutputToContain('The reviewer gave no result')
        ->assertFailed();

    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'gh issue create'));
});

it('reads the result from the result text when the session returns no structured output', function () {
    fakeReview(overrides: ['claude -p *' => Process::result((string) json_encode([
        'type' => 'result', 'is_error' => false, 'result' => (string) json_encode(['findings' => [], 'report' => 'Looks consistent.']),
    ]))]);

    $this->artisan('shipkit:review')
        ->expectsOutputToContain('Looks consistent.')
        ->assertSuccessful();
});

it('lets the reviewer read but never write', function () {
    fakeReview();

    $this->artisan('shipkit:review')->assertSuccessful();

    Process::assertRan(function ($process): bool {
        if (! str_starts_with($process->command, 'claude -p ') || ! preg_match("/--allowedTools '([^']+)'/", $process->command, $tools)) {
            return false;
        }

        return preg_split('/\s+/', $tools[1]) === ['Read', 'Glob', 'Grep', 'Agent', 'Skill'];
    });
});

it('hands the reviewers the diff, commits, and spec as files, so they need no shell, and clears them after', function () {
    $material = null;
    $written = [];

    fakeReview(overrides: [
        'claude -p *' => function ($process) use (&$material, &$written) {
            $material = reviewMaterialDirectory($process->command);
            $written = array_map(basename(...), glob("{$material}/*") ?: []);

            return reviewerFinds([]);
        },
    ]);

    $this->artisan('shipkit:review')->assertSuccessful();

    Process::assertRan(fn ($process) => str_starts_with($process->command, 'claude -p ')
        && str_contains($process->command, '/diff.patch')
        && str_contains($process->command, '/commits.txt')
        && str_contains($process->command, '/spec.md')
        && str_contains($process->command, 'shipkit-standards-reviewer')
        && str_contains($process->command, 'shipkit-spec-reviewer')
        && str_contains($process->command, 'each on the model its definition in .ai/agents pins')
        && str_contains($process->command, 'never blocks a push'));

    expect($written)->toContain('diff.patch', 'commits.txt', 'spec.md')
        ->and(is_dir((string) $material))->toBeFalse();
});

it('leaves the material of a review running at the same time alone, and clears what a killed one left', function () {
    $running = storage_path(ReviewContract::MATERIAL_DIRECTORY.'/running-'.Str::uuid());
    $killed = storage_path(ReviewContract::MATERIAL_DIRECTORY.'/killed-'.Str::uuid());

    foreach ([$running, $killed] as $directory) {
        File::ensureDirectoryExists($directory);
        File::put("{$directory}/diff.patch", 'another review');
    }

    touch($killed, now()->subDays(2)->getTimestamp());
    // File times come from the real clock, so moving the app's must not age a running review.
    $this->travel(2)->days();
    fakeReview();

    try {
        $this->artisan('shipkit:review')->assertSuccessful();

        expect(File::get("{$running}/diff.patch"))->toBe('another review')
            ->and(is_dir($killed))->toBeFalse();
    } finally {
        File::deleteDirectory($running);
        File::deleteDirectory($killed);
    }
});

it('has the Claude Spec reviewer compare against the commit messages when no spec issue is referenced', function () {
    fakeReview(overrides: [
        'git log --format=%B '.REVIEW_BASE.'..'.REVIEW_END => Process::result("Tidy order formatting\n"),
    ]);

    $this->artisan('shipkit:review')->assertSuccessful();

    Process::assertRan(fn ($process) => str_starts_with($process->command, 'claude -p ')
        && str_contains($process->command, 'There is no spec issue')
        && str_contains($process->command, 'commit messages in storage/framework/cache/shipkit-review/')
        && ! str_contains($process->command, 'spec.md'));
    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'gh issue view'));
});
