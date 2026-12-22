<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ReadsGitHubRepository;
use App\Console\Commands\Concerns\ReadsStringOptions;
use App\Console\Commands\Concerns\RunsGit;
use App\Support\Review\ReviewRunners;
use Dotenv\Dotenv;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Integrates the commits on the trunk, or on a short-lived local branch, the one way a change
 * reaches the trunk: rebase onto the trunk, run every check with `composer ci:check`, push to the
 * trunk, then review what was pushed. The checks are the
 * gate, so a red check pushes nothing. The review is feedback, not a gate: it runs after the push,
 * and its findings are fixed in the next increment. CI on the trunk then decides the deploy.
 * In a cloud session, or with --pr, it pushes the branch and opens a pull request instead.
 */
#[Signature('shipkit:ship
    {--review= : now reviews locally right after the push, ci leaves it to GitHub Actions, later leaves it to shipkit:review; shipkit.ship.review by default}
    {--pr : Push the current topic branch and open or update a pull request instead of pushing to the trunk (the default when shipkit.workflow.require_approval or shipkit.workflow.pull_requests is true, as in a cloud session)}')]
#[Description('Rebase onto the trunk, run every check, push, and review what was pushed')]
class ShipCommand extends Command
{
    use ReadsGitHubRepository, ReadsStringOptions, RunsGit;

    /**
     * Files left out of the batch size: lock files and code generated from other files.
     */
    public const array GENERATED = [
        '*.lock',
        'package-lock.json',
        'pnpm-lock.yaml',
        'resources/js/types/generated.ts',
        'resources/js/actions/*',
        'resources/js/routes/*',
        'resources/js/wayfinder/*',
    ];

    /**
     * How long `composer ci:check` may run, in seconds.
     */
    public const int CHECK_TIMEOUT = 3600;

    private const string DESTRUCTIVE_SCHEMA_CHANGE = '/->(?:dropColumn|renameColumn|dropSoftDeletes\\w*|dropTimestamps\\w*|dropMorphs|change)\\(|Schema::(?:drop|dropIfExists|rename)\\(/';

    public function handle(ExecutableFinder $executables, ReviewRunners $runners): int
    {
        $trunk = (string) config('shipkit.workflow.trunk', 'main');
        $review = $this->stringOption('review') ?? (string) config('shipkit.ship.review', 'now');
        $usePullRequest = (bool) $this->option('pr')
            || (bool) config('shipkit.workflow.require_approval', false)
            || (bool) config('shipkit.workflow.pull_requests', false);

        try {
            if (! in_array($review, ['now', 'ci', 'later'], true)) {
                throw new RuntimeException("--review takes now, ci, or later; got \"{$review}\".");
            }

            $branch = $this->ensureReady();

            if ($usePullRequest && $branch === $trunk) {
                throw new RuntimeException("Pull request mode requires a topic branch, not `{$trunk}`. Cut a short-lived branch (`git checkout -b <name>`) and run shipkit:ship again.");
            }

            if ($review !== 'later') {
                $this->ensureTheReviewCanRun($executables, $runners, $review);
            } elseif ($usePullRequest) {
                $this->ensureGitHubReady($executables);
            }

            $this->rebase($trunk);

            $count = (int) trim($this->git('rev-list --count '.escapeshellarg("origin/{$trunk}..HEAD"), 'counting the commits'));

            if ($count === 0) {
                $this->components->info("Nothing to ship: {$trunk} has no commits that origin/{$trunk} lacks.");

                return self::SUCCESS;
            }

            $this->warnAboutBatchSize($trunk);
            $this->warnAboutAge($trunk);
            $this->warnAboutDestructiveMigrations($trunk);
            $this->check($trunk);

            if ($usePullRequest) {
                return $this->shipPullRequest($trunk, $branch, $count, $review);
            }

            $base = trim($this->git('rev-parse '.escapeshellarg("origin/{$trunk}"), "reading origin/{$trunk}"));

            if (! $this->push($trunk)) {
                $this->components->warn("Someone pushed to {$trunk} first. Rebasing onto their work and checking again.");
                $this->rebase($trunk);
                $this->check($trunk);
                $base = trim($this->git('rev-parse '.escapeshellarg("origin/{$trunk}"), "reading origin/{$trunk}"));

                if (! $this->push($trunk)) {
                    throw new RuntimeException("{$trunk} moved again while checking. Run shipkit:ship again.");
                }

                $count = (int) trim($this->git("rev-list --count {$base}..HEAD", 'counting the pushed commits'));
            }

            $end = trim($this->git('rev-parse HEAD', 'reading the pushed commit'));
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Pushed {$count} ".($count === 1 ? 'commit' : 'commits')." to {$trunk}. CI runs on it now, and deploys it when every check passes.");

        if ($branch !== $trunk) {
            $this->catchUpTrunk($trunk, $branch);
        }

        if ($review === 'ci') {
            $this->components->info("GitHub Actions will review {$base}..{$end} and publish the findings.");

            return self::SUCCESS;
        }

        if ($review === 'later') {
            $this->components->info("Review it when you are ready: php artisan shipkit:review {$base}..{$end} --publish");

            return self::SUCCESS;
        }

        if ($this->call('shipkit:review', ['range' => "{$base}..{$end}", '--publish' => true]) !== self::SUCCESS) {
            $this->components->warn("The push stands, but no independent review finished and no shipkit/review status was set. shipkit:review-audit and shipkit:doctor will flag it until you run: php artisan shipkit:review {$base}..{$end} --publish");
        }

        return self::SUCCESS;
    }

    /**
     * Push a short-lived topic branch, open or reuse its GitHub pull request, and run or point to
     * its PR review.
     */
    private function shipPullRequest(string $trunk, string $branch, int $count, string $review): int
    {
        $repository = $this->gitHubRepository() ?? throw new RuntimeException('The origin remote is not on GitHub, so a pull request cannot be opened.');

        // A cloud session starts with a tracking ref for a branch GitHub does not have yet, which
        // fails the lease. Prune drops only refs of missing branches, so the lease still protects
        // commits someone else pushed.
        $this->git('remote prune origin', 'dropping references to deleted branches');

        $push = Process::run('git push --quiet --force-with-lease -u origin '.escapeshellarg($branch));

        if ($push->failed()) {
            throw new RuntimeException("The push of branch `{$branch}` failed: ".trim($push->errorOutput()));
        }

        [$prNumber, $prUrl, $created] = $this->openOrFindPullRequest($repository, $trunk, $branch);

        $action = $created ? 'opened' : 'updated';
        $this->components->info("Pushed {$count} ".($count === 1 ? 'commit' : 'commits')." to `{$branch}` and {$action} pull request #{$prNumber}: {$prUrl}");

        if ($review === 'ci') {
            $this->components->info('The pull request review will run in GitHub Actions.');

            return self::SUCCESS;
        }

        if ($review !== 'now') {
            $this->components->info("Review the pull request when ready: php artisan shipkit:review --pr={$prNumber} --publish");

            return self::SUCCESS;
        }

        $this->waitForPushedHead($repository, $prNumber);

        if ($this->call('shipkit:review', ['--pr' => (string) $prNumber, '--publish' => true]) !== self::SUCCESS) {
            $this->components->warn("The pull request stands, but the review did not finish. Run it again: php artisan shipkit:review --pr={$prNumber} --publish");
        }

        return self::SUCCESS;
    }

    /**
     * GitHub can report a pull request's previous head for some seconds after a push, and the
     * review would then read the previous commits.
     */
    private function waitForPushedHead(string $repository, int $pullRequest): void
    {
        $pushed = trim($this->git('rev-parse HEAD', 'reading the pushed commit'));

        for ($attempt = 0; $attempt < 15; $attempt++) {
            if (trim(Process::run("gh api repos/{$repository}/pulls/{$pullRequest} --jq .head.sha")->output()) === $pushed) {
                return;
            }

            Sleep::for(2)->seconds();
        }

        $this->components->warn("GitHub still reports an older commit for pull request #{$pullRequest}, so the review may miss the newest one.");
    }

    /**
     * Uses gh's REST calls, because cloud sessions refuse the GraphQL ones behind `gh pr`.
     *
     * @return array{0: int, 1: string, 2: bool} [number, url, created]
     */
    private function openOrFindPullRequest(string $repository, string $trunk, string $branch): array
    {
        $query = http_build_query(['state' => 'open', 'base' => $trunk, 'head' => Str::before($repository, '/').":{$branch}"]);
        $existing = Process::run('gh api '.escapeshellarg("repos/{$repository}/pulls?{$query}"));

        if ($existing->failed()) {
            throw new RuntimeException("Could not look for a pull request for `{$branch}`: ".trim($existing->errorOutput()));
        }

        $open = json_decode($existing->output(), true);
        $found = is_array($open) ? $this->pullRequest($open[0] ?? null) : null;

        if ($found !== null) {
            return [...$found, false];
        }

        $range = escapeshellarg("origin/{$trunk}..HEAD");
        $title = Str::before(trim($this->git("log --reverse --format=%s {$range}", 'reading the commit subjects')), "\n");
        $body = trim($this->git("log --reverse --format=%B {$range}", 'reading the commit messages'));

        $created = Process::run("gh api repos/{$repository}/pulls -f ".escapeshellarg("title={$title}").' -f '.escapeshellarg("head={$branch}").' -f '.escapeshellarg("base={$trunk}").' -f '.escapeshellarg("body={$body}"));

        if ($created->failed()) {
            throw new RuntimeException("Could not open a pull request for `{$branch}`: ".trim($created->errorOutput()));
        }

        $opened = $this->pullRequest(json_decode($created->output(), true))
            ?? throw new RuntimeException("GitHub created a pull request for `{$branch}`, but its number could not be read.");

        return [...$opened, true];
    }

    /**
     * @return array{0: int, 1: string}|null [number, url]
     */
    private function pullRequest(mixed $decoded): ?array
    {
        return is_array($decoded) && is_int($decoded['number'] ?? null) && is_string($decoded['html_url'] ?? null)
            ? [$decoded['number'], $decoded['html_url']]
            : null;
    }

    private function ensureGitHubReady(ExecutableFinder $executables): void
    {
        $repository = $this->gitHubRepository();

        $missing = match (true) {
            $executables->find('gh') === null => 'gh is not installed (https://cli.github.com).',
            $repository === null => 'The origin remote is not on GitHub, so a pull request cannot be opened.',
            ! $this->gitHubSignedIn($repository) => 'gh is not signed in: run `gh auth login`.',
            default => null,
        };

        if ($missing !== null) {
            throw new RuntimeException("{$missing} Opening a pull request needs it, so nothing was checked or pushed.");
        }
    }

    /**
     * The branch being shipped: the trunk, or a short-lived local branch whose commits go to it.
     *
     * @throws RuntimeException when HEAD is detached or the working tree has uncommitted changes
     */
    private function ensureReady(): string
    {
        $branch = trim($this->git('rev-parse --abbrev-ref HEAD', 'reading the current branch'));

        if ($branch === 'HEAD') {
            throw new RuntimeException('HEAD is detached. Check out the trunk, or a branch, and commit there.');
        }

        if (trim($this->git('status --porcelain --untracked-files=no', 'reading the working tree')) !== '') {
            throw new RuntimeException('The working tree has uncommitted changes. Commit them, or stash them, first: only commits are shipped.');
        }

        return $branch;
    }

    /**
     * The review runs after the push, so check first that it can: a push whose review cannot run
     * would leave the change unreviewed. `shipkit:doctor` checks the same, and more.
     *
     * @throws RuntimeException naming what is missing, and how to set it up
     */
    private function ensureTheReviewCanRun(ExecutableFinder $executables, ReviewRunners $runners, string $review): void
    {
        $chain = $runners->chain();
        $primary = $chain[0];
        $repository = $this->gitHubRepository();
        $installed = $review === 'now' ? $runners->installed($chain, $executables) : [];

        $missing = match (true) {
            $review === 'now' && $installed === [] => $runners->missingGuidance($chain),
            $executables->find('gh') === null => 'gh is not installed (https://cli.github.com).',
            $repository === null => 'The origin remote is not on GitHub, so there is nowhere to publish the review.',
            ! $this->gitHubSignedIn($repository) => 'gh is not signed in: run `gh auth login`.',
            default => null,
        };

        if ($missing === null && $review === 'now' && $installed !== [] && $installed[0]->name() !== $primary->name()) {
            $this->components->warn("{$primary->label()} ({$primary->binary()}) is not installed; the post-push review will fall back to {$installed[0]->label()}.");
        }

        if ($missing === null && $review === 'ci') {
            $secrets = Process::run('gh secret list --repo '.escapeshellarg($repository).' --json name --jq '.escapeshellarg('.[].name'));

            if ($secrets->failed()) {
                $missing = "Could not verify the {$primary->apiKeySecret()} repository secret on {$repository} for CI reviews.";
            } else {
                ['missing' => $missing, 'warning' => $warning] = $runners->ciSecretStatus($chain, explode("\n", trim($secrets->output())), $repository);

                if ($warning !== null) {
                    $this->components->warn($warning);
                }
            }
        }

        if ($missing !== null) {
            throw new RuntimeException("{$missing} The review after the push needs it, so nothing was checked or pushed. Set the project up with `php artisan shipkit:doctor --fix`, or ship with --review=later and review afterwards.");
        }
    }

    /**
     * Warn when the oldest commit being shipped is older than shipkit.ship.max_age_hours: work held
     * back that long is a big batch in the making. Author dates survive the rebase.
     */
    private function warnAboutAge(string $trunk): void
    {
        $limit = (int) config('shipkit.ship.max_age_hours', 24);
        $oldest = $this->oldestTimestamp('log --reverse --format=%at '.escapeshellarg("origin/{$trunk}..HEAD"));

        if ($limit <= 0 || $oldest === null) {
            return;
        }

        $hours = intdiv(now()->getTimestamp() - $oldest, 3600);

        if ($hours >= $limit) {
            $this->components->warn("The oldest commit here is {$hours} hours old, past the {$limit} the project allows. Ship at least daily: switch unfinished work off with a flag and ship it.");
        }
    }

    /**
     * After shipping from a branch, move the local trunk up to what was pushed, but only when that
     * is a fast-forward and the trunk is not checked out in another worktree.
     */
    private function catchUpTrunk(string $trunk, string $branch): void
    {
        $trunkMoved = Process::run('git merge-base --is-ancestor '.escapeshellarg($trunk).' HEAD')->successful()
            && Process::run('git branch -f '.escapeshellarg($trunk).' HEAD')->successful();

        $this->components->info($trunkMoved
            ? "Moved {$trunk} up to it. `{$branch}` is fully shipped: delete it, or keep committing on it and ship again today."
            : "Left the local {$trunk} as it is (it has its own commits, or is checked out elsewhere): run `git pull --rebase origin {$trunk}` there. `{$branch}` is fully shipped.");
    }

    /**
     * @throws RuntimeException when the commits conflict with the trunk
     */
    private function rebase(string $trunk): void
    {
        $this->git('fetch --quiet origin '.escapeshellarg($trunk), "fetching origin/{$trunk}");

        $rebase = Process::run('git rebase --quiet '.escapeshellarg("origin/{$trunk}"));

        if ($rebase->failed()) {
            Process::run('git rebase --abort');

            throw new RuntimeException("Your commits conflict with origin/{$trunk}, so nothing was shipped and the rebase was undone. Run `git pull --rebase origin {$trunk}`, resolve the conflicts, and ship again.");
        }
    }

    private function warnAboutBatchSize(string $trunk): void
    {
        $limit = (int) config('shipkit.ship.batch_lines', 400);
        $lines = 0;

        foreach (explode("\n", trim($this->git('diff --numstat '.escapeshellarg("origin/{$trunk}..HEAD"), 'measuring the batch'))) as $row) {
            $columns = explode("\t", $row, 3);

            if (count($columns) === 3 && ! $this->isGenerated($columns[2])) {
                $lines += (int) $columns[0] + (int) $columns[1];
            }
        }

        if ($limit > 0 && $lines > $limit) {
            $this->components->warn("This batch changes {$lines} lines, more than shipkit.ship.batch_lines ({$limit}). Big batches are where integration goes wrong: next time, ship each working step on its own.");
        }
    }

    /**
     * Warn about a migration whose up() drops, renames, or changes a column or table. Every push
     * deploys, so the code still running must keep working against the new schema: expand first,
     * contract in a later increment. A warning only, since that later contraction is legitimate,
     * and a git failure skips it.
     */
    private function warnAboutDestructiveMigrations(string $trunk): void
    {
        $changed = $this->gitOrNull('diff --name-only --diff-filter=AM '.escapeshellarg("origin/{$trunk}..HEAD").' -- database/migrations');

        if ($changed === null) {
            return;
        }

        $destructive = [];

        foreach (array_filter(explode("\n", trim($changed))) as $path) {
            $source = $this->gitOrNull('show '.escapeshellarg("HEAD:{$path}"));

            if ($source === null || ! str_contains($source, 'function up(')) {
                continue;
            }

            $up = Str::of($source)->after('function up(')->before('function down(')->toString();

            if (preg_match(self::DESTRUCTIVE_SCHEMA_CHANGE, $up) === 1) {
                $destructive[] = $path;
            }
        }

        if ($destructive !== []) {
            $this->components->warn('These migrations drop, rename, or change a column or table: '.implode(', ', $destructive).'. Every push deploys, so expand, then contract: the code still running must work with the new schema, and a column is dropped only in an increment after the code stopped using it (the migrations rule).');
        }
    }

    private function isGenerated(string $path): bool
    {
        foreach (self::GENERATED as $pattern) {
            if (fnmatch($pattern, $path) || fnmatch($pattern, basename($path))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Unset, for a child process, every variable the application loaded from its environment file
     * (`.env`, or the `.env.{environment}` Laravel chose instead). A child process inherits them,
     * and `phpunit.xml` does not override a variable that is already set, so without this
     * `composer ci:check` would run the tests as `APP_ENV=local` and fail where the same command
     * passes in a terminal. A variable the shell set to a different value stays: Laravel never
     * overwrites one, so a live value that differs from the file's came from the shell. One the
     * shell set to the file's own value cannot be told apart, and is unset.
     *
     * @return array<string, false>
     */
    private function withoutLoadedEnvironment(): array
    {
        $file = app()->environmentFilePath();

        if (! is_file($file)) {
            return [];
        }

        $loaded = array_filter(
            Dotenv::parse((string) file_get_contents($file)),
            fn (?string $value, string $key): bool => in_array(getenv($key), [false, $value], true),
            ARRAY_FILTER_USE_BOTH,
        );

        return array_fill_keys(array_keys($loaded), false);
    }

    /**
     * @throws RuntimeException when a check fails
     */
    private function check(string $trunk): void
    {
        $this->components->info('Running every check (composer ci:check).');

        $result = Process::timeout(self::CHECK_TIMEOUT)->env($this->withoutLoadedEnvironment())->run('composer ci:check');

        if ($result->failed()) {
            $this->line($this->tail($result));

            throw new RuntimeException('A check failed, so nothing was pushed. Fix it, commit, and ship again.');
        }

        if ($this->call('shipkit:checks', ['range' => "origin/{$trunk}..HEAD"]) !== self::SUCCESS) {
            throw new RuntimeException('These commits weaken a protected test, so nothing was pushed.');
        }
    }

    /**
     * Push to the trunk; false when the trunk moved since the rebase.
     *
     * @throws RuntimeException when the push fails for another reason
     */
    private function push(string $trunk): bool
    {
        $push = Process::run('git push --quiet origin '.escapeshellarg("HEAD:{$trunk}"));

        if ($push->successful()) {
            return true;
        }

        if (preg_match('/\b(rejected|fetch first|non-fast-forward)\b/', $push->errorOutput()) === 1) {
            return false;
        }

        throw new RuntimeException("The push to {$trunk} failed: ".trim($push->errorOutput()));
    }

    private function tail(ProcessResult $result): string
    {
        $lines = explode("\n", trim($result->output()."\n".$result->errorOutput()));

        return implode("\n", array_slice($lines, -30));
    }
}
