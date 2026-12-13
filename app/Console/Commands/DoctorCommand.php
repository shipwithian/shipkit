<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ReadsGitHubRepository;
use App\Console\Commands\Concerns\RunsGit;
use App\Support\Agents\AgentDefinitions;
use App\Support\Flags\Flags;
use App\Support\Review\ReviewRunners;
use App\Support\Review\TrunkReviewAudit;
use Closure;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Process;
use InvalidArgumentException;
use Laravel\Pennant\Feature;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Checks what ShipKit's workflow relies on outside the code: the GitHub settings behind the
 * `branches` rule (the trunk, the ruleset that keeps it from being deleted or force-pushed, and the
 * `review` label that `shipkit:ship` files findings under), and
 * the agent definitions installed in the gitignored `.claude/agents`, and the tools the workflow
 * runs: `gh` signed in to a GitHub origin, and `claude` for the review. Neither belongs in
 * `shipkit:verify`, which runs offline in CI. A missing tool or remote fails, since the workflow
 * cannot run without it; only an unreachable GitHub is skipped with a warning. A private repository
 * on a plan without rulesets gets a warning too, unless the project requires approval, which
 * nothing would then enforce. A repository with
 * no deploy hook secret gets a warning, because not every project deploys with Laravel Cloud.
 *
 * `--fix` sets up what it can: it installs the agent definitions, and, after showing the changes
 * and asking, makes the trunk GitHub's default branch, creates the trunk's ruleset, and creates the
 * `review` label. It never
 * deletes a branch: a `staging` branch left from the pull request workflow is reported for the
 * maintainer to fold into the trunk.
 */
#[Signature('shipkit:doctor
    {--fix : Set up what is missing, after confirmation}
    {--force : With --fix, change GitHub settings without asking}')]
#[Description('Check, and with --fix set up, the GitHub settings and agent definitions ShipKit\'s workflow relies on')]
class DoctorCommand extends Command
{
    use ReadsGitHubRepository, RunsGit;

    /**
     * The rule types GitHub must enforce on the trunk: no deletion, no force push.
     *
     * @var list<string>
     */
    private const array TRUNK_RULES = ['deletion', 'non_fast_forward'];

    /**
     * Required status check contexts when `shipkit.workflow.require_approval` is enabled.
     *
     * @var list<string>
     */
    private const array REQUIRED_STATUS_CHECKS = ['ci', 'flags-on', 'concurrency (mysql)', 'concurrency (pgsql)'];

    /**
     * What is wrong, each with the change that would fix it when the command can make it.
     *
     * @var list<array{message: string, fix: ?string, run: ?Closure(): ?string, onGitHub: bool}>
     */
    private array $problems = [];

    /**
     * @var list<string>
     */
    private array $passed = [];

    private ?string $repository = null;

    /**
     * The repository secret the `deploy` job in `.github/workflows/tests.yml` calls.
     */
    public const string DEPLOY_HOOK_SECRET = 'LARAVEL_CLOUD_DEPLOY_HOOK';

    public function handle(ExecutableFinder $executables, AgentDefinitions $agents, Flags $flags, ReviewRunners $runners, TrunkReviewAudit $trunkAudit): int
    {
        $this->checkAgents($agents);
        $this->checkReviewRunner($executables, $runners);
        $this->checkGitHub($executables, $runners, $trunkAudit);
        $this->warnAboutStaleFlags($flags);

        foreach ($this->passed as $line) {
            $this->components->info($line);
        }

        return $this->option('fix') ? $this->fix() : $this->report();
    }

    private function report(): int
    {
        if ($this->problems === []) {
            return self::SUCCESS;
        }

        $this->components->error('ShipKit\'s workflow is not fully set up in this project.');
        $this->components->bulletList(array_column($this->problems, 'message'));

        if (array_filter(array_column($this->problems, 'fix')) !== []) {
            $this->components->info('To set these up, run: php artisan shipkit:doctor --fix');
        }

        return self::FAILURE;
    }

    /**
     * Make every change the command knows how to make. Changes to GitHub are listed and confirmed
     * first; installing agent definitions only writes gitignored files, so it needs no question.
     */
    private function fix(): int
    {
        $fixable = array_values(array_filter($this->problems, fn (array $problem): bool => $problem['run'] !== null));

        if ($fixable === []) {
            return $this->problems === [] ? $this->nothingToFix() : $this->report();
        }

        $onGitHub = array_values(array_filter($fixable, fn (array $problem): bool => $problem['onGitHub']));

        if ($onGitHub !== [] && ! $this->confirmed($onGitHub)) {
            $fixable = array_values(array_filter($fixable, fn (array $problem): bool => ! $problem['onGitHub']));
        }

        $failed = false;

        foreach ($fixable as $problem) {
            $error = ($problem['run'])();

            if ($error === null) {
                $this->components->info("Done: {$problem['fix']}.");
            } else {
                $failed = true;
                $this->components->error("Could not: {$problem['fix']}. {$error}");
            }
        }

        $remaining = array_values(array_filter($this->problems, fn (array $problem): bool => ! in_array($problem, $fixable, true)));

        if ($remaining !== []) {
            $this->components->error('Still to do:');
            $this->components->bulletList(array_column($remaining, 'message'));
        }

        if ($failed || $remaining !== []) {
            return self::FAILURE;
        }

        if ($onGitHub !== []) {
            $this->nextSteps();
        }

        return self::SUCCESS;
    }

    /**
     * @param  list<array{message: string, fix: ?string, run: ?Closure(): ?string, onGitHub: bool}>  $changes
     */
    private function confirmed(array $changes): bool
    {
        $this->components->warn("--fix will change these settings of {$this->repository} on GitHub:");
        $this->components->bulletList(array_map(fn (array $problem): string => (string) $problem['fix'], $changes));

        if ($this->option('force')) {
            return true;
        }

        if (! $this->input->isInteractive()) {
            $this->components->error('Nothing on GitHub was changed. Without a prompt, pass --force to make these changes.');

            return false;
        }

        return $this->confirm("Make these changes to {$this->repository}?", false);
    }

    private function nothingToFix(): int
    {
        $this->components->info('Nothing to fix.');

        return self::SUCCESS;
    }

    private function nextSteps(): void
    {
        $trunk = $this->trunk();

        $this->components->info('Next:');
        $this->components->bulletList([
            "Where the app is hosted (Laravel Cloud: the environment's deployment settings), turn off push to deploy, so a push to `{$trunk}` deploys only after CI passes.",
            "Copy the environment's deploy hook URL into the repository secret the tests workflow calls: gh secret set ".self::DEPLOY_HOOK_SECRET,
            'Integrate every change with: php artisan shipkit:ship',
        ]);
    }

    /**
     * Warn about flags added more than shipkit.flags.stale_days ago: a flag is for work in
     * progress, so an old one is either finished and due for removal, or work held back too long.
     * A warning, never a failure.
     */
    private function warnAboutStaleFlags(Flags $flags): void
    {
        $limit = (int) config('shipkit.flags.stale_days', 30);

        if ($limit <= 0) {
            return;
        }

        foreach ($flags->files() as $class => $path) {
            $added = $this->oldestTimestamp('log --diff-filter=A --format=%at -- '.escapeshellarg($path));

            if ($added === null) {
                continue;
            }

            $days = intdiv(now()->getTimestamp() - $added, 86400);

            if ($days >= $limit) {
                $this->components->warn(Feature::name($class)." was added {$days} days ago. Once it is on for everyone, remove it and the code behind its off state, then run php artisan pennant:purge.");
            }
        }
    }

    private function checkAgents(AgentDefinitions $agents): void
    {
        if (! $agents->claudeCodeIsSetUp()) {
            return;
        }

        try {
            $outdated = $agents->outdated();
        } catch (InvalidArgumentException $exception) {
            $this->problem($exception->getMessage());

            return;
        }

        if ($outdated === []) {
            $this->passed[] = 'ShipKit\'s agent definitions are installed and current.';

            return;
        }

        $this->problem(
            'These agent definitions are missing or out of date in '.AgentDefinitions::TARGET_DIRECTORY.': '.implode(', ', $outdated).'. Run `php artisan shipkit:agents`; change a model or effort in shipkit.agents, not in the file.',
            'Installed ShipKit\'s agent definitions in '.AgentDefinitions::TARGET_DIRECTORY,
            function () use ($agents): ?string {
                $agents->install();

                return null;
            },
            onGitHub: false,
        );
    }

    private function checkGitHub(ExecutableFinder $executables, ReviewRunners $runners, TrunkReviewAudit $trunkAudit): void
    {
        $trunk = $this->trunk();
        $repository = $this->repository = $this->gitHubRepository();

        if ($repository === null) {
            $this->problem('The origin remote is not on GitHub. ShipKit\'s workflow files review findings as GitHub issues and protects the trunk with a GitHub ruleset: create the repository on GitHub, `git remote add origin` it, and push the trunk.');

            return;
        }

        if ($executables->find('gh') === null) {
            $this->problem('gh is not installed, so `shipkit:ship` cannot publish its review and these GitHub settings cannot be checked. Install it from https://cli.github.com, then run `gh auth login`.');

            return;
        }

        if (Process::run('gh auth status')->failed()) {
            $this->problem('gh is not signed in, so `shipkit:ship` cannot publish its review and these GitHub settings cannot be checked. Run `gh auth login`.');

            return;
        }

        $defaultBranch = Process::run("gh api repos/{$repository} --jq .default_branch");
        $trunkBranch = Process::run("gh api repos/{$repository}/branches/{$trunk} --jq .name");
        $trunkRules = $this->requiresApproval()
            ? Process::run("gh api repos/{$repository}/rules/branches/{$trunk}")
            : Process::run("gh api repos/{$repository}/rules/branches/{$trunk} --jq ".escapeshellarg('[.[].type] | join(",")'));
        $reviewLabel = Process::run("gh api repos/{$repository}/labels/".ReviewCommand::ISSUE_LABEL.' --jq .name');
        $staging = $trunk === 'staging' ? null : Process::run("gh api repos/{$repository}/branches/staging --jq .name");

        $rulesetsUnavailable = $this->planLacksRulesets($trunkRules);
        $unreachable = $defaultBranch->failed();

        foreach ([$trunkBranch, $rulesetsUnavailable ? null : $trunkRules, $reviewLabel, $staging] as $lookup) {
            $unreachable = $unreachable || ($lookup !== null && $lookup->failed() && ! str_contains($lookup->errorOutput(), '404'));
        }

        if ($unreachable) {
            $this->skip("could not reach GitHub for {$repository}, so its settings were not checked.");

            return;
        }

        $problems = count($this->problems);

        if ($trunkBranch->failed()) {
            $this->problem("The trunk `{$trunk}` does not exist on {$repository}. Push it, or set SHIPKIT_TRUNK (shipkit.workflow.trunk) to the branch every change is pushed to.");
        }

        if (trim($defaultBranch->output()) !== $trunk) {
            $this->problem(
                "GitHub's default branch is `".trim($defaultBranch->output())."`, not the trunk `{$trunk}`. Make `{$trunk}` the default branch in the repository settings.",
                "Make `{$trunk}` the default branch",
                fn (): ?string => $this->change("gh api -X PATCH repos/{$repository} -f default_branch={$trunk} --silent"),
            );
        }

        if ($rulesetsUnavailable) {
            $message = "GitHub does not offer rulesets for {$repository} on its current plan, so nothing there stops deleting or force-pushing the trunk `{$trunk}`. Upgrade the plan or make the repository public, then run `php artisan shipkit:doctor --fix`.";

            $this->requiresApproval()
                ? $this->problem("{$message} Until then, the approval that shipkit.workflow.require_approval asks for is not enforced.")
                : $this->components->warn($message);
        }

        if ($trunkBranch->successful() && $trunkRules->successful() && ! $this->protectsTheTrunk($trunkRules->output())) {
            $approval = $this->requiresApproval();
            $this->problem(
                $approval
                    ? "The trunk `{$trunk}` on GitHub does not enforce all required approval rules (no deletion, no force pushes, pull request approval, and CI status checks)."
                    : "Nothing stops deleting or force-pushing the trunk `{$trunk}` on GitHub. A ruleset should block both, so the history CI tested, deployed, and reviewed is never rewritten.",
                $approval
                    ? "Create or update a `{$trunk} (trunk)` ruleset that blocks deleting/force-pushing and requires pull request approval and CI checks on `{$trunk}`"
                    : "Create a `{$trunk} (trunk)` ruleset that blocks deleting and force-pushing `{$trunk}`",
                fn (): ?string => $this->protectTheTrunk($repository, $trunk),
            );
        }

        if ($reviewLabel->failed()) {
            $this->problem(
                'The `'.ReviewCommand::ISSUE_LABEL.'` label is missing, so `shipkit:ship` cannot file review findings under it.',
                'Create the `'.ReviewCommand::ISSUE_LABEL.'` label',
                fn (): ?string => $this->change("gh api repos/{$repository}/labels -f name=".ReviewCommand::ISSUE_LABEL.' -f color=d93f0b -f '.escapeshellarg('description=Findings from shipkit:review, fixed in the next increment').' --silent'),
            );
        }

        if ($staging !== null && $staging->successful()) {
            $this->problem("A `staging` branch remains from the pull request workflow. Merge what is left on it into `{$trunk}`, then delete it: changes are pushed to `{$trunk}` now.");
        }

        if (count($this->problems) === $problems) {
            $protection = $rulesetsUnavailable ? '' : ', protected from deletion and force pushes';
            $this->passed[] = "{$repository} works on the trunk `{$trunk}`, its default branch{$protection}, and has the `".ReviewCommand::ISSUE_LABEL.'` label.';
        }

        $this->warnAboutStaleReviewIssues($repository);
        $this->warnAboutUnreviewedTrunk($repository, $trunk, $trunkAudit);
        $this->checkRepositorySecrets($repository, $runners);
    }

    /**
     * Warn when the tip of `origin/<trunk>` is past the review grace window and has no
     * `shipkit/review` commit status (e.g. pushed directly without `shipkit:ship`). A warning,
     * never a failure.
     */
    private function warnAboutUnreviewedTrunk(string $repository, string $trunk, TrunkReviewAudit $trunkAudit): void
    {
        $result = $trunkAudit->inspectOrNull($repository, "origin/{$trunk}", ReviewAuditCommand::DEFAULT_GRACE_MINUTES);

        if ($result === null || $result->withinGrace || $result->reviewed) {
            return;
        }

        $this->components->warn("The tip of origin/{$trunk} ({$result->shortSha()}) is {$result->ageMinutes} minutes old and has no ".ReviewCommand::STATUS_CONTEXT." status. Backfill it with: php artisan shipkit:review <base>..{$result->sha} --publish");
    }

    /**
     * `shipkit:ship` reviews every push with the configured review runner chain
     * (`shipkit.review.runner` and `shipkit.review.fallback`), so at least one runner binary must
     * be on the PATH when reviews run locally (`shipkit.ship.review` is `now`).
     */
    private function checkReviewRunner(ExecutableFinder $executables, ReviewRunners $runners): void
    {
        try {
            $chain = $runners->chain();
        } catch (RuntimeException $exception) {
            $this->problem($exception->getMessage());

            return;
        }

        if ((string) config('shipkit.ship.review', 'now') === 'ci') {
            return;
        }

        $installed = $runners->installed($chain, $executables);

        if ($installed === []) {
            $this->problem($runners->missingGuidance($chain).' `shipkit:ship` needs an independent review runner.');

            return;
        }

        $primary = $chain[0];

        if ($installed[0]->name() !== $primary->name()) {
            $this->components->warn("{$primary->binary()} is not installed; `shipkit:ship` will fall back to {$installed[0]->label()}. Install {$primary->label()} from {$primary->installSite()} to use the primary runner.");
        }
    }

    /**
     * Check repository secrets: warn when no deploy hook secret is configured, and fail when CI
     * reviews (`shipkit.ship.review = ci`) lack an API key secret for any configured runner.
     */
    private function checkRepositorySecrets(string $repository, ReviewRunners $runners): void
    {
        $secrets = Process::run('gh secret list --repo '.escapeshellarg($repository).' --json name --jq '.escapeshellarg('.[].name'));

        if ($secrets->failed()) {
            return;
        }

        $names = explode("\n", trim($secrets->output()));

        if (! in_array(self::DEPLOY_HOOK_SECRET, $names, true)) {
            $this->components->warn('The repository has no '.self::DEPLOY_HOOK_SECRET.' secret, so CI deploys nothing. If the app deploys with Laravel Cloud, copy the environment\'s deploy hook URL into it: gh secret set '.self::DEPLOY_HOOK_SECRET.'. If it deploys another way, call that host from the deploy job in .github/workflows/tests.yml.');
        }

        if ((string) config('shipkit.ship.review', 'now') !== 'ci') {
            return;
        }

        try {
            $chain = $runners->chain();
        } catch (RuntimeException) {
            return;
        }

        ['missing' => $missing, 'warning' => $warning] = $runners->ciSecretStatus($chain, $names, $repository);

        if ($missing !== null) {
            $this->problem("shipkit.ship.review is set to `ci`, but {$missing}");

            return;
        }

        if ($warning !== null) {
            $this->components->warn($warning);
        }
    }

    /**
     * Warn about open review issues older than shipkit.ship.review_issue_days: review findings are
     * fixed in the next increment, before new work, so an old one means the loop stalled. A
     * warning, never a failure; an unreadable list is ignored.
     */
    private function warnAboutStaleReviewIssues(string $repository): void
    {
        $limit = (int) config('shipkit.ship.review_issue_days', 2);

        if ($limit <= 0) {
            return;
        }

        $result = Process::run('gh issue list --repo '.escapeshellarg($repository).' --label '.escapeshellarg(ReviewCommand::ISSUE_LABEL).' --state open --json number,createdAt,assignees');
        $issues = $result->successful() ? json_decode($result->output(), true) : null;

        if (! is_array($issues)) {
            return;
        }

        foreach ($issues as $issue) {
            if (! is_array($issue) || ! isset($issue['number'], $issue['createdAt']) || ! is_string($issue['createdAt'])) {
                continue;
            }

            $days = (int) Carbon::parse($issue['createdAt'])->diffInDays(now());

            if ($days >= $limit) {
                $assignees = [];

                if (is_array($issue['assignees'] ?? null)) {
                    foreach ($issue['assignees'] as $assignee) {
                        if (is_array($assignee) && is_string($assignee['login'] ?? null) && $assignee['login'] !== '') {
                            $assignees[] = '@'.$assignee['login'];
                        }
                    }
                }

                $owner = $assignees === [] ? '' : ' (assigned to '.implode(', ', $assignees).')';
                $this->components->warn("Review issue #{$issue['number']}{$owner} has been open for {$days} days. Fix its findings in the next increment, before new work.");
            }
        }
    }

    /**
     * Whether GitHub refused the trunk's rules because the plan offers no rulesets for a private
     * repository, rather than because it could not be reached or the token lacks access.
     */
    private function planLacksRulesets(ProcessResult $trunkRules): bool
    {
        return $trunkRules->failed()
            && str_contains($trunkRules->errorOutput(), '403')
            && str_contains($trunkRules->errorOutput(), 'Upgrade to GitHub');
    }

    /**
     * Whether GitHub enforces every required rule on the trunk. When `require_approval` is true,
     * checks the full rule payload for the configured approval count and required CI check contexts.
     */
    private function protectsTheTrunk(string $rulesOutput): bool
    {
        if (! $this->requiresApproval()) {
            return array_diff(self::TRUNK_RULES, explode(',', trim($rulesOutput))) === [];
        }

        $rules = json_decode($rulesOutput, true);

        if (! is_array($rules)) {
            return false;
        }

        $types = [];
        $approvalsMet = false;
        $checksMet = false;
        $requiredApprovals = max(1, (int) config('shipkit.workflow.approvals', 1));

        foreach ($rules as $rule) {
            if (! is_array($rule) || ! is_string($rule['type'] ?? null)) {
                continue;
            }

            $types[] = $rule['type'];
            $parameters = is_array($rule['parameters'] ?? null) ? $rule['parameters'] : [];

            if ($rule['type'] === 'pull_request' && (int) ($parameters['required_approving_review_count'] ?? 0) >= $requiredApprovals) {
                $approvalsMet = true;
            }

            if ($rule['type'] === 'required_status_checks' && is_array($parameters['required_status_checks'] ?? null)) {
                $contexts = array_values(array_filter(array_map(
                    fn (mixed $check): ?string => is_array($check) && is_string($check['context'] ?? null) ? $check['context'] : null,
                    $parameters['required_status_checks'],
                )));

                if (array_diff(self::REQUIRED_STATUS_CHECKS, $contexts) === []) {
                    $checksMet = true;
                }
            }
        }

        return array_diff(self::TRUNK_RULES, $types) === [] && $approvalsMet && $checksMet;
    }

    /**
     * Create the trunk's ruleset, or update one of the same name that is disabled or lacks a
     * rule, since GitHub refuses a second ruleset with a name already taken.
     */
    private function protectTheTrunk(string $repository, string $trunk): ?string
    {
        $existing = Process::run("gh api --paginate repos/{$repository}/rulesets --jq ".escapeshellarg('.[] | select(.name == '.json_encode("{$trunk} (trunk)").') | .id'));

        if ($existing->failed()) {
            return $this->firstLine($existing->errorOutput(), 'gh could not list the rulesets.');
        }

        $id = strtok(trim($existing->output()), "\n");

        return $id === false
            ? $this->change("gh api repos/{$repository}/rulesets --method POST --input - --silent", $this->trunkRuleset($trunk))
            : $this->change("gh api repos/{$repository}/rulesets/{$id} --method PUT --input - --silent", $this->trunkRuleset($trunk));
    }

    /**
     * The ruleset the `branches` rule asks for: the trunk can be neither deleted nor force-pushed.
     * By default it requires no pull request; when `shipkit.workflow.require_approval` is true, it
     * also requires pull request approval and passing CI checks, with optional bypass actors.
     */
    private function trunkRuleset(string $trunk): string
    {
        $rules = array_map(fn (string $type): array => ['type' => $type], self::TRUNK_RULES);
        $bypassActors = [];

        if ($this->requiresApproval()) {
            $rules[] = [
                'type' => 'pull_request',
                'parameters' => [
                    'required_approving_review_count' => max(1, (int) config('shipkit.workflow.approvals', 1)),
                    'dismiss_stale_reviews_on_push' => true,
                    'require_code_owner_review' => false,
                    'require_last_push_approval' => false,
                    'required_review_thread_resolution' => false,
                ],
            ];
            $rules[] = [
                'type' => 'required_status_checks',
                'parameters' => [
                    'strict_required_status_checks_policy' => false,
                    'required_status_checks' => array_map(
                        fn (string $context): array => ['context' => $context],
                        self::REQUIRED_STATUS_CHECKS,
                    ),
                ],
            ];
            $bypassActors = array_values((array) config('shipkit.workflow.approval_bypass_actors', []));
        }

        return (string) json_encode([
            'name' => "{$trunk} (trunk)",
            'target' => 'branch',
            'enforcement' => 'active',
            'conditions' => ['ref_name' => ['include' => ["refs/heads/{$trunk}"], 'exclude' => []]],
            'bypass_actors' => $bypassActors,
            'rules' => $rules,
        ], JSON_UNESCAPED_SLASHES);
    }

    private function requiresApproval(): bool
    {
        return (bool) config('shipkit.workflow.require_approval', false);
    }

    /**
     * Run a command that changes a GitHub setting, with optional standard input; null on success,
     * or why it failed.
     */
    private function change(string $command, ?string $input = null): ?string
    {
        $result = $input === null ? Process::run($command) : Process::input($input)->run($command);

        return $result->failed() ? $this->firstLine($result->errorOutput(), 'gh reported an error.') : null;
    }

    private function firstLine(string $output, string $fallback): string
    {
        $line = trim(strtok(trim($output), "\n") ?: '');

        return $line === '' ? $fallback : $line;
    }

    /**
     * @param  (Closure(): ?string)|null  $run
     */
    private function problem(string $message, ?string $fix = null, ?Closure $run = null, bool $onGitHub = true): void
    {
        $this->problems[] = ['message' => $message, 'fix' => $fix, 'run' => $run, 'onGitHub' => $onGitHub];
    }

    private function trunk(): string
    {
        return (string) config('shipkit.workflow.trunk', 'main');
    }

    private function skip(string $reason): void
    {
        $this->components->warn("Skipped: {$reason}");
    }
}
