<?php

use App\Console\Commands\ReviewCommand;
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

it('reviews the unpushed commits against their spec and prints the result without publishing it', function () {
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
    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'gh issue create') || str_contains($process->command, '/statuses/'));
});

it('gives the reviewer ten minutes', function () {
    fakeReview();

    $this->artisan('shipkit:review')->assertSuccessful();

    Process::assertRan(fn ($process) => str_starts_with($process->command, 'claude -p ') && $process->timeout === 600);
});

it('files the findings as one review issue and fails the status when a check was weakened', function () {
    $issueBody = null;

    fakeReview([
        ['severity' => 'fix-first', 'summary' => 'tests/Feature/OrderTest.php: the invariant test was deleted'],
        ['severity' => 'note', 'summary' => 'app/Models/Order.php: a remark'],
    ], [
        'gh issue create *' => captureIssueBody($issueBody),
    ]);

    expect(Artisan::call('shipkit:review', ['--publish' => true]))->toBe(0)
        ->and(Artisan::output())
        ->toContain('issues/90')
        ->not->toContain('could not be read');

    expect($issueBody)->not->toContain('could not be read');

    Process::assertRan(fn ($process) => str_starts_with($process->command, "gh issue create --repo 'acme/cafe' --label review ")
        && str_contains($process->command, "--assignee 'alice'"));
    Process::assertRan(fn ($process) => str_starts_with($process->command, 'gh api repos/acme/cafe/statuses/'.REVIEW_END.' -f state=failure -f context=shipkit/review ')
        && str_contains($process->command, 'target_url=https://github.com/acme/cafe/issues/90')
        && ! str_contains($process->command, 'unreadable'));
});

it('falls back to @me locally when the commit author has no GitHub login, and leaves unassigned in CI', function (bool $inCi, ?string $expectedAssignee) {
    $previous = getenv('GITHUB_ACTIONS');
    putenv($inCi ? 'GITHUB_ACTIONS=true' : 'GITHUB_ACTIONS');

    try {
        fakeReview([
            ['severity' => 'fix-next', 'summary' => 'app/Models/Order.php: missing ensure method'],
        ], [
            'gh api repos/acme/cafe/commits/'.REVIEW_END.' --jq .author.login' => Process::result("null\n"),
        ]);

        $this->artisan('shipkit:review --publish')->assertSuccessful();

        Process::assertRan(function ($process) use ($expectedAssignee): bool {
            if (! str_starts_with($process->command, "gh issue create --repo 'acme/cafe' --label review ")) {
                return false;
            }

            return $expectedAssignee === null
                ? ! str_contains($process->command, '--assignee ')
                : str_contains($process->command, "--assignee '{$expectedAssignee}'");
        });
    } finally {
        putenv($previous === false ? 'GITHUB_ACTIONS' : "GITHUB_ACTIONS={$previous}");
    }
})->with([
    'local run falls back to @me' => [false, '@me'],
    'CI run leaves issue unassigned' => [true, null],
]);

it('retries filing the review issue unassigned when GitHub rejects the assignee', function () {
    fakeReview([
        ['severity' => 'fix-next', 'summary' => 'app/Models/Order.php: missing ensure method'],
    ], [
        'gh issue create *' => fn ($process) => str_contains($process->command, '--assignee')
            ? Process::result('', "could not assign 'alice' to issue", 1)
            : Process::result("https://github.com/acme/cafe/issues/90\n"),
    ]);

    expect(Artisan::call('shipkit:review', ['--publish' => true]))->toBe(0)
        ->and(Artisan::output())
        ->toContain('Could not assign the review issue to alice; filing it unassigned.');

    Process::assertRan(fn ($process) => str_starts_with($process->command, "gh issue create --repo 'acme/cafe' --label review ")
        && str_contains($process->command, "--assignee 'alice'"));
    Process::assertRan(fn ($process) => str_starts_with($process->command, "gh issue create --repo 'acme/cafe' --label review ")
        && ! str_contains($process->command, '--assignee '));
});

it('files nothing, and passes the status, when there is nothing to change', function (array $findings) {
    fakeReview($findings);

    $this->artisan('shipkit:review --publish')->assertSuccessful();

    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'gh issue create'));
    Process::assertRan(fn ($process) => str_starts_with($process->command, 'gh api repos/acme/cafe/statuses/'.REVIEW_END.' -f state=success -f context=shipkit/review '));
})->with([
    'no findings' => [[]],
    'only notes' => [[['severity' => 'note', 'summary' => 'a remark']]],
]);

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

    $this->artisan('shipkit:review abc1234..def5678 --publish')
        ->expectsOutputToContain('abc1234 is not an ancestor of def5678')
        ->assertFailed();

    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'claude -p ') || str_starts_with($process->command, 'gh issue create') || str_contains($process->command, '/statuses/'));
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

it('warns and annotates the published review issue and commit status when the spec issue cannot be read', function () {
    $issueBody = null;

    fakeReview([
        ['severity' => 'fix-next', 'summary' => 'app/Models/Order.php: missing ensure method'],
    ], [
        "gh issue view '41' --json title,body,comments" => Process::result('', 'GraphQL: Could not resolve to an Issue', 1),
        'gh issue create *' => captureIssueBody($issueBody),
    ]);

    expect(Artisan::call('shipkit:review', ['--publish' => true]))->toBe(0)
        ->and(Artisan::output())
        ->toContain('Spec issue #41 could not be read (GraphQL: Could not resolve to an Issue); this review checked commit messages instead of the spec.');

    expect($issueBody)
        ->toContain('> [!WARNING]')
        ->toContain('Spec issue #41 could not be read; this review checked commit messages instead of the spec.')
        ->not->toContain('GraphQL: Could not resolve to an Issue');

    Process::assertRan(fn ($process) => str_starts_with($process->command, 'gh api repos/acme/cafe/statuses/'.REVIEW_END.' -f state=success -f context=shipkit/review ')
        && str_contains($process->command, 'Reviewed: 1 fix-next (spec #41 unreadable)'));
});

it('annotates the commit status without filing an issue when the spec is unreadable and there are no actionable findings', function () {
    fakeReview([], [
        "gh issue view '41' --json title,body,comments" => Process::result('', 'GraphQL: Could not resolve to an Issue', 1),
    ]);

    expect(Artisan::call('shipkit:review', ['--publish' => true]))->toBe(0)
        ->and(Artisan::output())
        ->toContain('Spec issue #41 could not be read (GraphQL: Could not resolve to an Issue); this review checked commit messages instead of the spec.');

    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'gh issue create'));
    Process::assertRan(fn ($process) => str_starts_with($process->command, 'gh api repos/acme/cafe/statuses/'.REVIEW_END.' -f state=success -f context=shipkit/review ')
        && str_contains($process->command, 'Reviewed: no findings (spec #41 unreadable)'));
});

it('caps the commit status description at GitHub\'s 140-character limit while preserving the unreadable-spec suffix', function (string $issue, bool $keepsSuffix) {
    fakeReview([
        ['severity' => 'fix-first', 'summary' => 'a'],
        ['severity' => 'fix-next', 'summary' => 'b'],
        ['severity' => 'note', 'summary' => 'c'],
    ], [
        "gh issue view '{$issue}' --json title,body,comments" => Process::result('', 'Not found', 1),
    ]);

    expect(Artisan::call('shipkit:review', ['--issue' => $issue, '--publish' => true]))->toBe(0);

    Process::assertRan(function ($process) use ($issue, $keepsSuffix): bool {
        if (! str_starts_with($process->command, 'gh api repos/acme/cafe/statuses/'.REVIEW_END)) {
            return false;
        }

        if (preg_match("/-f 'description=([^']+)'/", $process->command, $match) !== 1) {
            return false;
        }

        $description = $match[1];

        return mb_strlen($description) <= ReviewCommand::STATUS_DESCRIPTION_LIMIT
            && str_contains($description, '...')
            && (! $keepsSuffix || str_ends_with($description, " (spec #{$issue} unreadable)"));
    });
})->with([
    'summary truncated to preserve suffix' => [str_repeat('9', 95), true],
    'extreme issue identifier still capped' => [str_repeat('9', 150), false],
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

it('says what is missing when claude, or gh for publishing, is not installed', function (array $installed, string $arguments, string $message) {
    programsInstalled($installed);
    fakeReview();

    $this->artisan("shipkit:review {$arguments}")
        ->expectsOutputToContain($message)
        ->assertFailed();
})->with([
    'no claude' => [['gh'], '', 'None of the configured review runners (claude, codex) are installed'],
    'no gh when publishing' => [['claude'], '--publish', 'gh is not installed'],
]);

it('needs no gh to review without publishing', function () {
    programsInstalled(['claude']);
    fakeReview();

    $this->artisan('shipkit:review')->assertSuccessful();
});

it('publishes nothing when the reviewer gives no result', function () {
    fakeReview(overrides: ['claude -p *' => Process::result('', 'Error: usage limit reached', 1)]);

    $this->artisan('shipkit:review --publish')
        ->expectsOutputToContain('The reviewer gave no result')
        ->assertFailed();

    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'gh issue create') || str_contains($process->command, '/statuses/'));
});

it('fails, and says so, when GitHub refuses the issue or the status', function (string $refused, string $message) {
    fakeReview([['severity' => 'fix-next', 'summary' => 'a change']], [$refused => Process::result('', 'HTTP 403: Resource not accessible by integration', 1)]);

    $this->artisan('shipkit:review --publish')
        ->expectsOutputToContain($message)
        ->assertFailed();
})->with([
    'the issue' => ['gh issue create *', 'Not published: GitHub refused filing the review issue'],
    'the status' => ['gh api repos/acme/cafe/statuses/*', 'Not published: GitHub refused setting the shipkit/review status'],
]);

it('still records the review on the commit when GitHub refuses the issue', function () {
    fakeReview([['severity' => 'fix-next', 'summary' => 'a change']], ['gh issue create *' => Process::result('', 'could not add label: \'review\' not found', 1)]);

    $this->artisan('shipkit:review --publish')
        ->expectsOutputToContain('not found')
        ->assertFailed();

    Process::assertRan(fn ($process) => str_starts_with($process->command, 'gh api repos/acme/cafe/statuses/'.REVIEW_END.' -f state=success '));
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
