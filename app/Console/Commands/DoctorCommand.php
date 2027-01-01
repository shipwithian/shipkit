<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ReadsGitHubRepository;
use App\Console\Commands\Concerns\RunsGit;
use App\Support\Agents\AgentDefinitions;
use App\Support\Flags\Flags;
use App\Support\Review\ReviewRunners;
use Closure;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\Process;
use InvalidArgumentException;
use Laravel\Pennant\Feature;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Checks what ShipKit's workflow relies on outside the code: the trunk on GitHub and the ruleset
 * that keeps it from being deleted or force-pushed, the agent definitions installed in the
 * gitignored `.claude/agents`, and the tools the workflow runs: `gh` signed in to a GitHub origin,
 * and a client for reviews. None of it belongs in `shipkit:verify`, which runs offline in CI. An
 * unreachable GitHub is skipped with a warning, and so are a plan without rulesets, a missing
 * review client, and a missing deploy hook secret, because not every project needs them.
 *
 * `--fix` sets up what it can: it installs the agent definitions, and, after showing the changes
 * and asking, makes the trunk GitHub's default branch and creates the trunk's ruleset.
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

    /**
     * The repository secret the `deploy` job in `.github/workflows/tests.yml` calls.
     */
    public const string DEPLOY_HOOK_SECRET = 'LARAVEL_CLOUD_DEPLOY_HOOK';

    public function handle(ExecutableFinder $executables, AgentDefinitions $agents, Flags $flags, ReviewRunners $runners): int
    {
        $this->checkAgents($agents);
        $this->checkReviewRunner($executables, $runners);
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

    private function checkGitHub(ExecutableFinder $executables): void
    {
        $trunk = $this->trunk();
        $repository = $this->repository = $this->gitHubRepository();

        if ($repository === null) {
            $this->problem('The origin remote is not on GitHub. ShipKit\'s workflow runs CI there and protects the trunk with a GitHub ruleset: create the repository on GitHub, `git remote add origin` it, and push the trunk.');

            return;
        }

        if ($executables->find('gh') === null) {
            $this->problem('gh is not installed, so `shipkit:ship` cannot see whether CI is red and these GitHub settings cannot be checked. Install it from https://cli.github.com, then run `gh auth login`.');

            return;
        }

        if (Process::run('gh auth status')->failed()) {
            $this->problem('gh is not signed in, so `shipkit:ship` cannot see whether CI is red and these GitHub settings cannot be checked. Run `gh auth login`.');

            return;
        }

        $defaultBranch = Process::run("gh api repos/{$repository} --jq .default_branch");
        $trunkBranch = Process::run("gh api repos/{$repository}/branches/{$trunk} --jq .name");
        $trunkRules = Process::run("gh api repos/{$repository}/rules/branches/{$trunk} --jq ".escapeshellarg('[.[].type] | join(",")'));

        $rulesetsUnavailable = $this->planLacksRulesets($trunkRules);
        $unreachable = $defaultBranch->failed();

        foreach ([$trunkBranch, $rulesetsUnavailable ? null : $trunkRules] as $lookup) {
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
            $this->components->warn("GitHub does not offer rulesets for {$repository} on its current plan, so nothing there stops deleting or force-pushing the trunk `{$trunk}`. Upgrade the plan or make the repository public, then run `php artisan shipkit:doctor --fix`.");
        }

        if ($trunkBranch->successful() && $trunkRules->successful() && ! $this->protectsTheTrunk($trunkRules->output())) {
            $this->problem(
                "Nothing stops deleting or force-pushing the trunk `{$trunk}` on GitHub. A ruleset should block both, so the history CI tested and deployed is never rewritten.",
                "Create a `{$trunk} (trunk)` ruleset that blocks deleting and force-pushing `{$trunk}`",
                fn (): ?string => $this->protectTheTrunk($repository, $trunk),
            );
        }

        if (count($this->problems) === $problems) {
            $protection = $rulesetsUnavailable ? '' : ', protected from deletion and force pushes';
            $this->passed[] = "{$repository} works on the trunk `{$trunk}`, its default branch{$protection}.";
        }

        $this->warnAboutTheDeployHook($repository);
    }

    /**
     * A review needs Codex or Claude Code. Without either, shipping still works, so a missing client
     * is a warning; a name in `shipkit.review` that is not supported is a problem.
     */
    private function checkReviewRunner(ExecutableFinder $executables, ReviewRunners $runners): void
    {
        try {
            $chain = $runners->chain();
        } catch (RuntimeException $exception) {
            $this->problem($exception->getMessage());

            return;
        }

        if ($runners->installed($chain, $executables) === []) {
            $this->components->warn($runners->missingGuidance($chain).' Until then, pushes that touch sign-in, access, or stored data go unreviewed.');
        }
    }

    /**
     * Warn when CI has no deploy hook to call, so nobody mistakes a green push for a deploy.
     */
    private function warnAboutTheDeployHook(string $repository): void
    {
        $secrets = Process::run('gh secret list --repo '.escapeshellarg($repository).' --json name --jq '.escapeshellarg('.[].name'));

        if ($secrets->successful() && ! in_array(self::DEPLOY_HOOK_SECRET, explode("\n", trim($secrets->output())), true)) {
            $this->components->warn('The repository has no '.self::DEPLOY_HOOK_SECRET.' secret, so CI deploys nothing. If the app deploys with Laravel Cloud, copy the environment\'s deploy hook URL into it: gh secret set '.self::DEPLOY_HOOK_SECRET.'. If it deploys another way, call that host from the deploy job in .github/workflows/tests.yml.');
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

    private function protectsTheTrunk(string $rules): bool
    {
        return array_diff(self::TRUNK_RULES, explode(',', trim($rules))) === [];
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
     * The trunk can be neither deleted nor force-pushed, and needs no pull request.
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
