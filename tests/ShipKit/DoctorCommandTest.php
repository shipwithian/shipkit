<?php

use App\Support\Flags\Flags;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Process\FakeProcessResult;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

uses(TestCase::class);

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

/**
 * What GitHub answers about a private repository's rules on a plan without rulesets.
 */
function rulesetsNeedAPaidPlan(): FakeProcessResult
{
    return Process::result('', 'gh: Upgrade to GitHub Pro or make this repository public to enable this feature. (HTTP 403)', 1);
}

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
    fakeGitHub(['gh auth status' => Process::result('', 'You are not logged into any GitHub hosts.', 1), 'gh api repos/acme/cafe --jq .default_branch' => Process::result('', 'To get started, run: gh auth login', 4)]);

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

it('warns that the plan offers no rulesets for a private repository, and still checks the rest', function () {
    fakeGitHub([
        TRUNK_RULES_LOOKUP => rulesetsNeedAPaidPlan(),
        'gh api repos/acme/cafe/labels/review --jq .name' => Process::result('', 'gh: Not Found (HTTP 404)', 1),
    ]);

    $this->artisan('shipkit:doctor')
        ->expectsOutputToContain('GitHub does not offer rulesets for acme/cafe')
        ->expectsOutputToContain('`review` label is missing')
        ->doesntExpectOutputToContain('could not reach GitHub')
        ->assertFailed();
});

it('passes without claiming the trunk is protected when only the plan stands in the way', function () {
    fakeGitHub([TRUNK_RULES_LOOKUP => rulesetsNeedAPaidPlan()]);

    $this->artisan('shipkit:doctor')
        ->expectsOutputToContain('works on the trunk `main`')
        ->doesntExpectOutputToContain('protected from deletion')
        ->assertSuccessful();
});

it('fixes the rest with --fix when the plan offers no rulesets', function () {
    fakePullRequestRepository([TRUNK_RULES_LOOKUP => rulesetsNeedAPaidPlan()]);

    $this->artisan('shipkit:doctor --fix --force --no-interaction')->assertSuccessful();

    Process::assertRan(FIX_COMMANDS[0]);
    Process::assertRan(FIX_COMMANDS[1]);
    Process::assertNotRan(TRUNK_RULESET_CREATE);
});

it('fails when approval is required but the plan offers no rulesets to enforce it', function () {
    config(['shipkit.workflow.require_approval' => true]);
    fakeGitHub(['gh api repos/acme/cafe/rules/branches/main' => rulesetsNeedAPaidPlan()]);

    $this->artisan('shipkit:doctor')
        ->expectsOutputToContain('GitHub does not offer rulesets for acme/cafe')
        ->assertFailed();
});

it('skips when GitHub refuses the rules for a reason other than the plan', function () {
    fakeGitHub([TRUNK_RULES_LOOKUP => Process::result('', 'gh: Resource not accessible by personal access token (HTTP 403)', 1)]);

    $this->artisan('shipkit:doctor')
        ->expectsOutputToContain('could not reach GitHub')
        ->assertSuccessful();
});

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
