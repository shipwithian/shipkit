<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ReadsGitHubRepository;
use App\Console\Commands\Concerns\RunsGit;
use App\Support\Agents\AgentDefinitions;
use App\Support\Flags\Flags;
use Closure;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Process;
use InvalidArgumentException;
use Laravel\Pennant\Feature;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Checks what ShipKit's workflow relies on outside the code: the GitHub settings behind the
 * `branches` rule (the trunk, the ruleset that keeps it from being deleted or force-pushed, and the
 * `review` label that `shipkit:ship` files findings under), and
 * the agent definitions installed in the gitignored `.claude/agents`. Neither belongs in
 * `shipkit:verify`, which runs offline in CI. A check that cannot run (no `gh`, not signed in, not
 * on GitHub, offline) is skipped with a warning, never failed.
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

    public function handle(ExecutableFinder $executables, AgentDefinitions $agents, Flags $flags): int
    {
        $this->checkAgents($agents);
        $this->checkGitHub($executables);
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
            "Copy the environment's deploy hook URL into the repository secret the tests workflow calls: gh secret set LARAVEL_CLOUD_DEPLOY_HOOK",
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

    private function checkGitHub(ExecutableFinder $executables): void
    {
        $trunk = $this->trunk();
        $repository = $this->repository = $this->gitHubRepository();

        if ($repository === null) {
            $this->skip('the origin remote is not on GitHub, so its settings were not checked.');

            return;
        }

        if ($executables->find('gh') === null) {
            $this->skip('gh is not installed, so the GitHub settings were not checked. Install it from https://cli.github.com.');

            return;
        }

        if (Process::run('gh auth status')->failed()) {
            $this->skip('gh is not signed in, so the GitHub settings were not checked. Run `gh auth login`.');

            return;
        }

        $defaultBranch = Process::run("gh api repos/{$repository} --jq .default_branch");
        $trunkBranch = Process::run("gh api repos/{$repository}/branches/{$trunk} --jq .name");
        $trunkRules = Process::run("gh api repos/{$repository}/rules/branches/{$trunk} --jq ".escapeshellarg('[.[].type] | join(",")'));
        $reviewLabel = Process::run("gh api repos/{$repository}/labels/".ReviewCommand::ISSUE_LABEL.' --jq .name');
        $staging = $trunk === 'staging' ? null : Process::run("gh api repos/{$repository}/branches/staging --jq .name");

        $unreachable = $defaultBranch->failed();

        foreach ([$trunkBranch, $trunkRules, $reviewLabel, $staging] as $lookup) {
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

        if ($trunkBranch->successful() && $trunkRules->successful() && ! $this->protectsTheTrunk($trunkRules->output())) {
            $this->problem(
                "Nothing stops deleting or force-pushing the trunk `{$trunk}` on GitHub. A ruleset should block both, so the history CI tested, deployed, and reviewed is never rewritten.",
                "Create a `{$trunk} (trunk)` ruleset that blocks deleting and force-pushing `{$trunk}`",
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
            $this->passed[] = "{$repository} works on the trunk `{$trunk}`, its default branch, protected from deletion and force pushes, and has the `".ReviewCommand::ISSUE_LABEL.'` label.';
        }

        $this->warnAboutStaleReviewIssues($repository);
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

        $result = Process::run('gh issue list --repo '.escapeshellarg($repository).' --label '.escapeshellarg(ReviewCommand::ISSUE_LABEL).' --state open --json number,createdAt');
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
                $this->components->warn("Review issue #{$issue['number']} has been open for {$days} days. Fix its findings in the next increment, before new work.");
            }
        }
    }

    /**
     * Whether the comma-separated rule types GitHub enforces on the trunk include every one in
     * TRUNK_RULES.
     */
    private function protectsTheTrunk(string $ruleTypes): bool
    {
        return array_diff(self::TRUNK_RULES, explode(',', trim($ruleTypes))) === [];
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
     * The ruleset the `branches` rule asks for: the trunk can be neither deleted nor force-pushed,
     * by anyone. It requires no pull request, because every change is pushed with `shipkit:ship`.
     */
    private function trunkRuleset(string $trunk): string
    {
        return (string) json_encode([
            'name' => "{$trunk} (trunk)",
            'target' => 'branch',
            'enforcement' => 'active',
            'conditions' => ['ref_name' => ['include' => ["refs/heads/{$trunk}"], 'exclude' => []]],
            'bypass_actors' => [],
            'rules' => array_map(fn (string $type): array => ['type' => $type], self::TRUNK_RULES),
        ], JSON_UNESCAPED_SLASHES);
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
