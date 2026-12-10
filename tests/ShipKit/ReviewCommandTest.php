<?php

use App\Console\Commands\ReviewCommand;
use App\Support\Review\CodexReviewRunner;
use App\Support\Review\ReviewContract;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Process\FakeProcessResult;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\ExecutableFinder;

uses(TestCase::class);

const REVIEW_BASE = '1111111aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

const REVIEW_END = '4a3821c0d5e1f2a3b4c5d6e7f8091a2b3c4d5e6f';

/**
 * Pretend the given programs are installed.
 *
 * @param  list<string>  $installed
 */
function programsInstalled(array $installed): void
{
    app()->instance(ExecutableFinder::class, new class($installed) extends ExecutableFinder
    {
        /**
         * @param  list<string>  $installed
         */
        public function __construct(private array $installed) {}

        public function find(string $name, ?string $default = null, array $extraDirs = []): ?string
        {
            return in_array($name, $this->installed, true) ? "/usr/local/bin/{$name}" : $default;
        }
    });
}

/**
 * What the reviewer session prints with --output-format json and a --json-schema.
 *
 * @param  list<array{severity: string, summary: string}>  $findings
 */
function reviewerFinds(array $findings, string $report = "## Standards\n\nThe review."): FakeProcessResult
{
    return Process::result((string) json_encode([
        'type' => 'result',
        'is_error' => false,
        'result' => 'Done.',
        'structured_output' => ['findings' => $findings, 'report' => $report],
    ]));
}

/**
 * Fake JSON returned by `gh issue view <n> --json title,body,comments`.
 *
 * @param  list<array{author: array{login: string}, body: string}>  $comments
 */
function fakeIssueSpec(string $title, string $body = '', array $comments = []): FakeProcessResult
{
    return Process::result((string) json_encode([
        'title' => $title,
        'body' => $body,
        'comments' => $comments,
    ]));
}

/**
 * Fake `gh issue create` or `gh pr comment` while capturing the markdown written to `--body-file`.
 */
function captureIssueBody(?string &$body, string $url = "https://github.com/acme/cafe/issues/90\n"): Closure
{
    return function ($process) use (&$body, $url): FakeProcessResult {
        if (preg_match("/--body-file '([^']+)'/", $process->command, $match)) {
            $body = (string) file_get_contents($match[1]);
        }

        return Process::result($url);
    };
}

/**
 * Fake two unpushed commits on the trunk `main`, whose messages refer to spec #41, reviewed by a
 * session that finds the given findings.
 *
 * @param  list<array{severity: string, summary: string}>  $findings
 * @param  array<string, FakeProcessResult|Closure>  $overrides
 */
function fakeReview(array $findings = [], array $overrides = []): void
{
    $range = REVIEW_BASE.'..'.REVIEW_END;

    Process::fake([
        "git fetch --quiet origin 'main'" => Process::result(),
        "git rev-parse --verify 'origin/main^{commit}'" => Process::result(REVIEW_BASE."\n"),
        "git rev-parse --verify 'HEAD^{commit}'" => Process::result(REVIEW_END."\n"),
        "git rev-list --count {$range}" => Process::result("2\n"),
        'git merge-base --is-ancestor '.REVIEW_BASE.' '.REVIEW_END => Process::result(),
        "git log --format=%B {$range}" => Process::result("Add the order total\n\nRefs #41\n"),
        'git diff '.REVIEW_BASE.' '.REVIEW_END => Process::result("diff --git a/app/Models/Order.php b/app/Models/Order.php\n+// a change\n"),
        "git log --format='%h %s%n%n%b' {$range}" => Process::result("4a3821c Add the order total\n\nRefs #41\n"),
        'git diff --name-only '.REVIEW_BASE.' '.REVIEW_END => Process::result("app/Models/Order.php\n"),
        "gh issue view '41' --json title,body,comments" => fakeIssueSpec('the spec', 'Implement the order total.'),
        'claude -p *' => reviewerFinds($findings),
        'git remote get-url origin' => Process::result("git@github.com:acme/cafe.git\n"),
        'gh api repos/acme/cafe/commits/'.REVIEW_END.' --jq .author.login' => Process::result("alice\n"),
        'gh issue create *' => Process::result("https://github.com/acme/cafe/issues/90\n"),
        'gh api repos/acme/cafe/statuses/*' => Process::result(),
        ...$overrides,
    ]);
}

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
        'claude -p *' => function () use (&$specContents) {
            $specContents = (string) file_get_contents(storage_path(ReviewContract::MATERIAL_DIRECTORY.'/spec.md'));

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
        'claude -p *' => function () use (&$specContents) {
            $specContents = (string) file_get_contents(storage_path(ReviewContract::MATERIAL_DIRECTORY.'/spec.md'));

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
    fakeReview();
    $material = storage_path('framework/cache/shipkit-review');

    $this->artisan('shipkit:review')->assertSuccessful();

    Process::assertRan(fn ($process) => str_starts_with($process->command, 'claude -p ')
        && str_contains($process->command, 'storage/framework/cache/shipkit-review/diff.patch')
        && str_contains($process->command, 'storage/framework/cache/shipkit-review/commits.txt')
        && str_contains($process->command, 'storage/framework/cache/shipkit-review/spec.md')
        && str_contains($process->command, 'shipkit-standards-reviewer')
        && str_contains($process->command, 'shipkit-spec-reviewer')
        && str_contains($process->command, 'never blocks a push'));

    expect(is_dir($material))->toBeFalse();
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
        && str_contains((string) $process->input, 'storage/framework/cache/shipkit-review/diff.patch'));

    Process::assertRan(fn ($process) => str_starts_with($process->command, 'codex exec ')
        && str_contains($process->command, '--ignore-user-config')
        && str_contains($process->command, 'spec-output.json')
        && str_contains((string) $process->input, 'storage/framework/cache/shipkit-review/spec.md')
        && str_contains((string) $process->input, '#41'));

    expect(is_dir(storage_path('framework/cache/shipkit-review')))->toBeFalse();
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
        && str_contains((string) $process->input, 'storage/framework/cache/shipkit-review/commits.txt'));
});

it('has the Claude Spec reviewer compare against the commit messages when no spec issue is referenced', function () {
    fakeReview(overrides: [
        'git log --format=%B '.REVIEW_BASE.'..'.REVIEW_END => Process::result("Tidy order formatting\n"),
    ]);

    $this->artisan('shipkit:review')->assertSuccessful();

    Process::assertRan(fn ($process) => str_starts_with($process->command, 'claude -p ')
        && str_contains($process->command, 'There is no spec issue')
        && str_contains($process->command, 'commit messages in storage/framework/cache/shipkit-review/commits.txt')
        && ! str_contains($process->command, 'spec.md'));
    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'gh issue view'));
});

it('stops the codex review, running nothing, when a reviewer brief is missing', function () {
    $agents = storage_path('framework/testing/review-agents');
    File::ensureDirectoryExists($agents);
    File::put("{$agents}/shipkit-spec-reviewer.md", "---\nname: shipkit-spec-reviewer\n---\nThe spec brief.\n");
    File::delete("{$agents}/shipkit-standards-reviewer.md");
    Process::fake();

    $material = [
        'diff.patch' => 'storage/'.ReviewContract::MATERIAL_DIRECTORY.'/diff.patch',
        'commits.txt' => 'storage/'.ReviewContract::MATERIAL_DIRECTORY.'/commits.txt',
        'changed-files.txt' => 'storage/'.ReviewContract::MATERIAL_DIRECTORY.'/changed-files.txt',
    ];

    try {
        expect(fn () => (new CodexReviewRunner($agents))->review(REVIEW_BASE, REVIEW_END, null, $material, 60))
            ->toThrow(RuntimeException::class, '.ai/agents/shipkit-standards-reviewer.md is missing or empty');
    } finally {
        File::deleteDirectory($agents);
    }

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

it('reviews a pull request by number and posts findings as a PR comment instead of a review issue', function () {
    $commentBody = null;

    fakeReview([
        ['severity' => 'fix-next', 'summary' => 'app/Models/Order.php: missing ensure method'],
    ], [
        "gh pr view '42' --repo 'acme/cafe' --json baseRefOid,headRefOid" => Process::result((string) json_encode([
            'baseRefOid' => REVIEW_BASE,
            'headRefOid' => REVIEW_END,
        ])),
        "git cat-file -e '".REVIEW_BASE."^{commit}'" => Process::result(),
        "git cat-file -e '".REVIEW_END."^{commit}'" => Process::result(),
        'gh pr comment *' => captureIssueBody($commentBody, "https://github.com/acme/cafe/pull/42#issuecomment-1\n"),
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
        "gh pr view '42' --repo 'acme/cafe' --json baseRefOid,headRefOid" => Process::result((string) json_encode([
            'baseRefOid' => REVIEW_BASE,
            'headRefOid' => REVIEW_END,
        ])),
        "git cat-file -e '".REVIEW_BASE."^{commit}'" => Process::result('', '', 1),
        "git fetch --quiet origin '".REVIEW_BASE."'" => Process::result(),
        "git cat-file -e '".REVIEW_END."^{commit}'" => Process::result('', '', 1),
        "git fetch --quiet origin 'pull/42/head'" => Process::result(),
    ]);

    $this->artisan('shipkit:review --pr=42 --publish')->assertSuccessful();

    Process::assertRan("git fetch --quiet origin '".REVIEW_BASE."'");
    Process::assertRan("git fetch --quiet origin 'pull/42/head'");
    Process::assertNotRan(fn ($process) => str_starts_with($process->command, 'gh pr comment') || str_starts_with($process->command, 'gh issue create'));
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
