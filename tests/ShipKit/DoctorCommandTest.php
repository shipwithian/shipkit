<?php

use App\Support\Flags\Flags;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Process\FakeProcessResult;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\ExecutableFinder;

uses(TestCase::class);

/**
 * Pretend `gh`, `claude`, and `codex` are installed or not.
 */
function ghInstalled(bool $installed, bool $claude = true, bool $codex = true): void
{
    app()->instance(ExecutableFinder::class, new class(array_keys(array_filter(['gh' => $installed, 'claude' => $claude, 'codex' => $codex]))) extends ExecutableFinder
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
 * Fake the git and gh calls of a project on GitHub that is set up for the trunk `main`: it is the
 * default branch, a ruleset blocks deleting and force-pushing it, the `review` label exists, the
 * deploy hook secret is set, and no `staging` branch is left. Override any call.
 *
 * @param  array<string, FakeProcessResult>  $overrides
 */
function fakeGitHub(array $overrides = []): void
{
    Process::fake([
        'git remote get-url origin' => Process::result("git@github.com:acme/cafe.git\n"),
        'gh auth status' => Process::result(),
        'gh api repos/acme/cafe --jq .default_branch' => Process::result("main\n"),
        'gh api repos/acme/cafe/branches/main --jq .name' => Process::result("main\n"),
        TRUNK_RULES_LOOKUP => Process::result("deletion,non_fast_forward\n"),
        'gh api repos/acme/cafe/labels/review --jq .name' => Process::result("review\n"),
        'gh api repos/acme/cafe/branches/staging --jq .name' => Process::result('', 'gh: Branch not found (HTTP 404)', 1),
        'gh issue list *' => Process::result("[]\n"),
        'git rev-parse --verify *' => Process::result('', '', 1),
        "gh secret list --repo 'acme/cafe' --json name --jq '.[].name'" => Process::result("LARAVEL_CLOUD_DEPLOY_HOOK\n"),
        ...$overrides,
    ]);
}

/**
 * Point the application at a scratch project whose boost.json lists the given agents.
 *
 * @param  list<string>  $boostAgents
 */
function doctorInScratchProject(array $boostAgents): string
{
    $basePath = sys_get_temp_dir().'/shipkit-doctor-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($basePath);
    File::put("{$basePath}/boost.json", (string) json_encode(['agents' => $boostAgents]));
    app()->setBasePath($basePath);

    return $basePath;
}

/**
 * A repository still set up for the pull request workflow: `staging` is the default branch, the
 * trunk has no ruleset, and the `review` label is missing.
 *
 * @param  array<string, FakeProcessResult>  $overrides
 */
function fakePullRequestRepository(array $overrides = []): void
{
    fakeGitHub([
        'gh api repos/acme/cafe --jq .default_branch' => Process::result("staging\n"),
        'gh api repos/acme/cafe/labels/review --jq .name' => Process::result('', 'gh: Not Found (HTTP 404)', 1),
        TRUNK_RULES_LOOKUP => Process::result("\n"),
        TRUNK_RULESET_ID_LOOKUP => Process::result("\n"),
        TRUNK_RULESET_CREATE => Process::result(),
        'gh api -X PATCH repos/acme/cafe -f default_branch=main --silent' => Process::result(),
        "gh api repos/acme/cafe/labels -f name=review -f color=d93f0b -f 'description=Findings from shipkit:review, fixed in the next increment' --silent" => Process::result(),
        ...$overrides,
    ]);
}

/**
 * The call that lists the rule types GitHub enforces on a branch of acme/cafe.
 */
function trunkRulesLookup(string $trunk): string
{
    return "gh api repos/acme/cafe/rules/branches/{$trunk} --jq '[.[].type] | join(\",\")'";
}

const TRUNK_RULES_LOOKUP = "gh api repos/acme/cafe/rules/branches/main --jq '[.[].type] | join(\",\")'";

const TRUNK_RULESET_ID_LOOKUP = "gh api --paginate repos/acme/cafe/rulesets --jq '.[] | select(.name == \"main (trunk)\") | .id'";

const TRUNK_RULESET_CREATE = 'gh api repos/acme/cafe/rulesets --method POST --input - --silent';

const FIX_COMMANDS = [
    'gh api -X PATCH repos/acme/cafe -f default_branch=main --silent',
    "gh api repos/acme/cafe/labels -f name=review -f color=d93f0b -f 'description=Findings from shipkit:review, fixed in the next increment' --silent",
    TRUNK_RULESET_CREATE,
];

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

it('passes when the trunk is the default branch and the review label exists', function () {
    fakeGitHub();

    $this->artisan('shipkit:doctor')
        ->expectsOutputToContain('works on the trunk `main`')
        ->assertSuccessful();
});

it('reads an https remote', function () {
    fakeGitHub(['git remote get-url origin' => Process::result("https://github.com/acme/cafe.git\n")]);

    $this->artisan('shipkit:doctor')->assertSuccessful();
});

it('fails when the trunk does not exist on GitHub', function () {
    config(['shipkit.workflow.trunk' => 'trunk']);
    fakeGitHub([
        'gh api repos/acme/cafe --jq .default_branch' => Process::result("trunk\n"),
        'gh api repos/acme/cafe/branches/trunk --jq .name' => Process::result('', 'gh: Branch not found (HTTP 404)', 1),
        trunkRulesLookup('trunk') => Process::result("\n"),
    ]);

    $this->artisan('shipkit:doctor')
        ->expectsOutputToContain('SHIPKIT_TRUNK')
        ->doesntExpectOutputToContain('Nothing stops deleting')
        ->assertFailed();
});

it('fails with the fix when the trunk is not GitHub\'s default branch', function () {
    fakeGitHub(['gh api repos/acme/cafe --jq .default_branch' => Process::result("staging\n")]);

    $this->artisan('shipkit:doctor')
        ->expectsOutputToContain('default branch is `staging`')
        ->expectsOutputToContain('php artisan shipkit:doctor --fix')
        ->assertFailed();
});

it('fails when no ruleset protects the trunk', function (string $rules) {
    fakeGitHub([TRUNK_RULES_LOOKUP => Process::result("{$rules}\n")]);

    $this->artisan('shipkit:doctor')
        ->expectsOutputToContain('Nothing stops deleting or force-pushing the trunk `main`')
        ->expectsOutputToContain('php artisan shipkit:doctor --fix')
        ->assertFailed();
})->with([
    'no rules' => '',
    'deletion only' => 'deletion',
    'force pushes only' => 'non_fast_forward',
]);

it('creates the trunk ruleset with --fix: no deletion, no force pushes, no bypass, no pull requests', function () {
    fakeGitHub([
        TRUNK_RULES_LOOKUP => Process::result("\n"),
        TRUNK_RULESET_ID_LOOKUP => Process::result("\n"),
        TRUNK_RULESET_CREATE => Process::result(),
    ]);

    $this->artisan('shipkit:doctor --fix --force --no-interaction')
        ->expectsOutputToContain('Create a `main (trunk)` ruleset')
        ->assertSuccessful();

    Process::assertRan(function ($process): bool {
        $ruleset = json_decode((string) $process->input, true);

        return $process->command === TRUNK_RULESET_CREATE && $ruleset === [
            'name' => 'main (trunk)',
            'target' => 'branch',
            'enforcement' => 'active',
            'conditions' => ['ref_name' => ['include' => ['refs/heads/main'], 'exclude' => []]],
            'bypass_actors' => [],
            'rules' => [['type' => 'deletion'], ['type' => 'non_fast_forward']],
        ];
    });
});

it('updates a disabled or partial trunk ruleset with --fix instead of creating a second one', function () {
    fakeGitHub([
        TRUNK_RULES_LOOKUP => Process::result("deletion\n"),
        TRUNK_RULESET_ID_LOOKUP => Process::result("42\n"),
        'gh api repos/acme/cafe/rulesets/42 --method PUT --input - --silent' => Process::result(),
    ]);

    $this->artisan('shipkit:doctor --fix --force --no-interaction')->assertSuccessful();

    Process::assertRan(fn ($process): bool => $process->command === 'gh api repos/acme/cafe/rulesets/42 --method PUT --input - --silent'
        && json_decode((string) $process->input, true)['rules'] === [['type' => 'deletion'], ['type' => 'non_fast_forward']]);
    Process::assertNotRan(TRUNK_RULESET_CREATE);
});

it('fails when the review label is missing', function () {
    fakeGitHub(['gh api repos/acme/cafe/labels/review --jq .name' => Process::result('', 'gh: Not Found (HTTP 404)', 1)]);

    $this->artisan('shipkit:doctor')
        ->expectsOutputToContain('`review` label is missing')
        ->assertFailed();
});

it('reports a staging branch left from the pull request workflow, and never deletes it', function () {
    fakeGitHub(['gh api repos/acme/cafe/branches/staging --jq .name' => Process::result("staging\n")]);

    $this->artisan('shipkit:doctor --fix --force --no-interaction')
        ->expectsOutputToContain('A `staging` branch remains')
        ->assertFailed();

    Process::assertNotRan(fn ($process) => str_contains($process->command, '-X DELETE'));
});

it('fails when gh is not installed, since the review and the trunk ruleset need it', function () {
    ghInstalled(false);
    fakeGitHub();

    $this->artisan('shipkit:doctor')
        ->expectsOutputToContain('gh is not installed, so `shipkit:ship` cannot publish its review')
        ->assertFailed();
});

it('fails when gh is not signed in', function () {
    fakeGitHub(['gh auth status' => Process::result('', 'You are not logged into any GitHub hosts.', 1)]);

    $this->artisan('shipkit:doctor')
        ->expectsOutputToContain('gh auth login')
        ->assertFailed();
});

it('fails when the remote is not on GitHub', function () {
    fakeGitHub(['git remote get-url origin' => Process::result("git@gitlab.com:acme/cafe.git\n")]);

    $this->artisan('shipkit:doctor')
        ->expectsOutputToContain('not on GitHub')
        ->assertFailed();

    Process::assertNotRan('gh auth status');
});

it('fails without an origin remote', function () {
    fakeGitHub(['git remote get-url origin' => Process::result('', "error: No such remote 'origin'", 2)]);

    $this->artisan('shipkit:doctor')
        ->expectsOutputToContain('not on GitHub')
        ->assertFailed();
});

it('fails when claude is not installed, since shipkit:ship reviews with it', function () {
    ghInstalled(true, claude: false, codex: false);
    fakeGitHub();

    $this->artisan('shipkit:doctor')
        ->expectsOutputToContain('None of the configured review runners (claude, codex) are installed')
        ->assertFailed();
});

it('warns without failing when primary runner claude is missing but fallback codex is installed', function () {
    ghInstalled(true, claude: false, codex: true);
    fakeGitHub();

    $this->artisan('shipkit:doctor')
        ->expectsOutputToContain('claude is not installed; `shipkit:ship` will fall back to Codex')
        ->assertSuccessful();
});

it('warns, without failing, when the deploy hook secret is missing', function () {
    fakeGitHub(["gh secret list --repo 'acme/cafe' --json name --jq '.[].name'" => Process::result("OTHER_SECRET\n")]);

    $this->artisan('shipkit:doctor')
        ->expectsOutputToContain('no LARAVEL_CLOUD_DEPLOY_HOOK secret')
        ->assertSuccessful();
});

it('says nothing about the deploy hook when the secrets cannot be listed', function () {
    fakeGitHub(["gh secret list --repo 'acme/cafe' --json name --jq '.[].name'" => Process::result('', 'HTTP 403: Resource not accessible', 1)]);

    $this->artisan('shipkit:doctor')
        ->doesntExpectOutputToContain('LARAVEL_CLOUD_DEPLOY_HOOK')
        ->assertSuccessful();
});

it('skips instead of failing when GitHub cannot be reached', function (string $call) {
    fakeGitHub([$call => Process::result('', 'error connecting to api.github.com', 1)]);

    $this->artisan('shipkit:doctor')
        ->expectsOutputToContain('could not reach GitHub')
        ->assertSuccessful();
})->with([
    'the repository' => 'gh api repos/acme/cafe --jq .default_branch',
    'the label' => 'gh api repos/acme/cafe/labels/review --jq .name',
    'the trunk\'s rules' => TRUNK_RULES_LOOKUP,
]);

it('fails when the agent definitions are missing for Claude Code', function () {
    doctorInScratchProject(['claude_code']);
    fakeGitHub();

    $this->artisan('shipkit:doctor')
        ->expectsOutputToContain('php artisan shipkit:agents')
        ->assertFailed();
});

it('passes when the agent definitions are installed and current', function () {
    doctorInScratchProject(['claude_code']);
    fakeGitHub();
    $this->artisan('shipkit:agents')->assertSuccessful();

    $this->artisan('shipkit:doctor')
        ->expectsOutputToContain('agent definitions are installed and current')
        ->assertSuccessful();
});

it('still checks the agent definitions when gh is missing', function () {
    doctorInScratchProject(['claude_code']);
    ghInstalled(false);
    fakeGitHub();

    $this->artisan('shipkit:doctor')
        ->expectsOutputToContain('php artisan shipkit:agents')
        ->assertFailed();
});

it('sets up a repository from the pull request workflow with --fix, after confirmation', function () {
    fakePullRequestRepository();

    $this->artisan('shipkit:doctor --fix')
        ->expectsOutputToContain('Make `main` the default branch')
        ->expectsOutputToContain('Create the `review` label')
        ->expectsConfirmation('Make these changes to acme/cafe?', 'yes')
        ->expectsOutputToContain('turn off push to deploy')
        ->assertSuccessful();

    foreach (FIX_COMMANDS as $command) {
        Process::assertRan($command);
    }
});

it('changes nothing when the confirmation is declined', function () {
    fakePullRequestRepository();

    $this->artisan('shipkit:doctor --fix')
        ->expectsConfirmation('Make these changes to acme/cafe?', 'no')
        ->assertFailed();

    foreach (FIX_COMMANDS as $command) {
        Process::assertNotRan($command);
    }
});

it('needs --force to fix without a prompt', function () {
    fakePullRequestRepository();

    $this->artisan('shipkit:doctor --fix --no-interaction')
        ->expectsOutputToContain('--force')
        ->assertFailed();

    foreach (FIX_COMMANDS as $command) {
        Process::assertNotRan($command);
    }

    $this->artisan('shipkit:doctor --fix --force --no-interaction')->assertSuccessful();

    foreach (FIX_COMMANDS as $command) {
        Process::assertRan($command);
    }
});

it('fixes only what is wrong', function () {
    fakePullRequestRepository(['gh api repos/acme/cafe/labels/review --jq .name' => Process::result("review\n")]);

    $this->artisan('shipkit:doctor --fix')
        ->expectsConfirmation('Make these changes to acme/cafe?', 'yes')
        ->assertSuccessful();

    Process::assertRan(FIX_COMMANDS[0]);
    Process::assertNotRan(FIX_COMMANDS[1]);
});

it('reports a change GitHub refuses and stays failed', function () {
    fakePullRequestRepository([FIX_COMMANDS[0] => Process::result('', 'gh: Must have admin rights to Repository. (HTTP 403)', 1)]);

    $this->artisan('shipkit:doctor --fix')
        ->expectsConfirmation('Make these changes to acme/cafe?', 'yes')
        ->expectsOutputToContain('Must have admin rights')
        ->assertFailed();

    Process::assertRan(FIX_COMMANDS[1]);
});

it('says so when --fix finds nothing to change', function () {
    fakeGitHub();

    $this->artisan('shipkit:doctor --fix')
        ->expectsOutputToContain('Nothing to fix')
        ->assertSuccessful();
});

it('installs the agent definitions with --fix, without asking, even when gh is missing', function () {
    $basePath = doctorInScratchProject(['claude_code']);
    ghInstalled(false);
    fakeGitHub();

    $this->artisan('shipkit:doctor --fix')
        ->expectsOutputToContain('Installed ShipKit\'s agent definitions')
        ->expectsOutputToContain('gh is not installed')
        ->assertFailed();

    expect(File::exists("{$basePath}/.claude/agents/shipkit-explorer.md"))->toBeTrue();
});

it('warns about a flag added long ago, without failing', function (int $daysOld, bool $warns) {
    fakeGitHub(['git log --diff-filter=A --format=%at -- *' => Process::result((now()->getTimestamp() - $daysOld * 86400)."\n")]);
    app()->instance(Flags::class, new Flags(__DIR__.'/Fixtures/Flags', 'Tests\ShipKit\Fixtures\Flags'));
    require_once __DIR__.'/Fixtures/Flags/NewCheckout.php';
    require_once __DIR__.'/Fixtures/Flags/WeeklyDigest.php';

    $command = $this->artisan('shipkit:doctor');
    $warns
        ? $command->expectsOutputToContain("new-checkout was added {$daysOld} days ago")
        : $command->doesntExpectOutputToContain('days ago');
    $command->assertSuccessful()->run();
})->with([
    'two months' => [60, true],
    'a week' => [7, false],
]);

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
            && array_column($payload['rules'][3]['parameters']['required_status_checks'], 'context') === ['ci', 'flags-on', 'concurrency (mysql)', 'concurrency (pgsql)'];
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
            ['context' => 'flags-on'],
            ['context' => 'concurrency (mysql)'],
            ['context' => 'concurrency (pgsql)'],
        ]]],
    ], true],
    'too few approvals' => [[
        ['type' => 'deletion'],
        ['type' => 'non_fast_forward'],
        ['type' => 'pull_request', 'parameters' => ['required_approving_review_count' => 1]],
        ['type' => 'required_status_checks', 'parameters' => ['required_status_checks' => [
            ['context' => 'ci'],
            ['context' => 'flags-on'],
            ['context' => 'concurrency (mysql)'],
            ['context' => 'concurrency (pgsql)'],
        ]]],
    ], false],
    'missing concurrency check' => [[
        ['type' => 'deletion'],
        ['type' => 'non_fast_forward'],
        ['type' => 'pull_request', 'parameters' => ['required_approving_review_count' => 2]],
        ['type' => 'required_status_checks', 'parameters' => ['required_status_checks' => [
            ['context' => 'ci'],
            ['context' => 'flags-on'],
        ]]],
    ], false],
]);
