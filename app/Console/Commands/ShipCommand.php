<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\IsolatesChildProcesses;
use App\Console\Commands\Concerns\ReadsGitHubRepository;
use App\Console\Commands\Concerns\ReadsStringOptions;
use App\Console\Commands\Concerns\RunsGit;
use App\Support\Review\ReviewRunners;
use App\Support\Ship\CheckOutput;
use App\Support\Ship\ShipFailed;
use App\Support\Ship\ShipLock;
use App\Support\Ship\TrunkCheckout;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Integrates the commits on the trunk, or on a short-lived local branch, the one way a change
 * reaches the trunk: wait for any other session of this clone that is shipping, rebase onto the
 * trunk, run every check with `composer ci:check`, and the browser tests when the frontend changed,
 * push to the trunk, then review what was pushed. A branch is never pushed as a branch. The checks
 * are the gate, so a red check pushes nothing. The review is feedback, not a gate: it runs after the
 * push, and its findings are fixed in the next increment. CI on the trunk then decides the deploy.
 *
 * Exit codes: 0 shipped, or nothing to ship; 1 any other failure, such as uncommitted changes or a
 * missing tool; 2 the commits conflict with the trunk; 3 a check is red; 4 another session held the
 * ship lock too long; 5 the push was refused. Nothing reached the trunk unless it is 0.
 */
#[Signature('shipkit:ship
    {--review= : now reviews locally right after the push, ci leaves it to GitHub Actions, later leaves it to shipkit:review; shipkit.ship.review by default}
    {--pr : Push the current topic branch and open or update a pull request instead of pushing to the trunk (enabled automatically when shipkit.workflow.require_approval is true)}')]
#[Description('Rebase onto the trunk, run every check, push, and review what was pushed')]
class ShipCommand extends Command
{
    use IsolatesChildProcesses, ReadsGitHubRepository, ReadsStringOptions, RunsGit;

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
     * What the browser tests cover. A change to any of it runs them before the push.
     */
    public const array FRONTEND = [
        'resources/js',
        'resources/css',
        'resources/views',
        'tests/Browser',
        'vite.config.ts',
        'package.json',
        'package-lock.json',
    ];

    /**
     * How long each check command may run, in seconds.
     */
    public const int CHECK_TIMEOUT = 3600;

    /**
     * How long installing changed dependencies may take, in seconds.
     */
    public const int INSTALL_TIMEOUT = 900;

    /**
     * How long to wait for other sessions to finish shipping, in seconds.
     */
    public const int LOCK_TIMEOUT = 3600;

    /**
     * How many untracked files to name before only counting the rest.
     */
    private const int LISTED_FILES = 20;

    private const string BROWSER_TESTS = 'composer test:browser';

    private const string DESTRUCTIVE_SCHEMA_CHANGE = '/->(?:dropColumn|renameColumn|dropSoftDeletes\\w*|dropTimestamps\\w*|dropMorphs|change)\\(|Schema::(?:drop|dropIfExists|rename)\\(/';

    public function handle(ExecutableFinder $executables, ReviewRunners $runners, ShipLock $lock): int
    {
        $trunk = (string) config('shipkit.workflow.trunk', 'main');
        $review = $this->stringOption('review') ?? (string) config('shipkit.ship.review', 'now');
        $usePullRequest = (bool) $this->option('pr') || (bool) config('shipkit.workflow.require_approval', false);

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

            if (! $usePullRequest) {
                $branch = $this->waitForTurn($lock, $branch);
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
            $this->warnAboutRedTrunk($trunk);
            $this->check($trunk);

            if ($usePullRequest) {
                $this->shipPullRequest($trunk, $branch, $count, $review);
                $this->askForTheOutput();

                return self::SUCCESS;
            }

            $base = trim($this->git('rev-parse '.escapeshellarg("origin/{$trunk}"), "reading origin/{$trunk}"));

            if (! $this->push($trunk)) {
                $this->components->warn("Someone pushed to {$trunk} first. Rebasing onto their work and checking again.");
                $this->rebase($trunk);
                $this->check($trunk);
                $base = trim($this->git('rev-parse '.escapeshellarg("origin/{$trunk}"), "reading origin/{$trunk}"));

                if (! $this->push($trunk)) {
                    throw new ShipFailed("{$trunk} moved again while checking. Run shipkit:ship again.", ShipFailed::PUSH_REFUSED);
                }

                $count = (int) trim($this->git("rev-list --count {$base}..HEAD", 'counting the pushed commits'));
            }

            $end = trim($this->git('rev-parse HEAD', 'reading the pushed commit'));
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return $exception instanceof ShipFailed ? $exception->exitCode : self::FAILURE;
        } finally {
            $lock->release();
        }

        $this->components->info("Pushed {$count} ".($count === 1 ? 'commit' : 'commits')." to {$trunk}. CI runs on it now, and deploys it when every check passes.");

        if ($branch !== $trunk) {
            $this->catchUpTrunk($trunk, $branch);
        }

        $this->reviewPush($base, $end, $review);
        $this->askForTheOutput();

        return self::SUCCESS;
    }

    /**
     * Review the pushed commits now, or say who will. The push stands whatever the review does.
     */
    private function reviewPush(string $base, string $end, string $review): void
    {
        if ($review === 'ci') {
            $this->components->info("GitHub Actions will review {$base}..{$end} and publish the findings.");

            return;
        }

        if ($review === 'later') {
            $this->components->info("Review it when you are ready: php artisan shipkit:review {$base}..{$end} --publish");

            return;
        }

        if ($this->call('shipkit:review', ['range' => "{$base}..{$end}", '--publish' => true]) !== self::SUCCESS) {
            $this->components->warn("The push stands, but no independent review finished and no shipkit/review status was set. shipkit:review-audit and shipkit:doctor will flag it until you run: php artisan shipkit:review {$base}..{$end} --publish");
        }
    }

    /**
     * The user reviews what was delivered in production, not the code, so end on the reminder to
     * confirm the deploy and show it.
     */
    private function askForTheOutput(): void
    {
        $url = config('shipkit.workflow.production_url');
        $where = is_string($url) && $url !== '' ? " with links to {$url}" : '';

        $this->components->info("Once CI is green, show the user what this delivered{$where}: the output table in .ai/rules/general.md.");
    }

    /**
     * Take the ship lock, so sessions in other worktrees of this clone neither push in between nor
     * check against a trunk that is about to move. The review runs after it is released.
     *
     * @return string the branch being shipped, read again after a wait
     */
    private function waitForTurn(ShipLock $lock, string $branch): string
    {
        $gitDirectory = trim($this->git('rev-parse --path-format=absolute --git-common-dir', 'finding the shared git directory'));

        $waited = $lock->acquire($gitDirectory, base_path(), self::LOCK_TIMEOUT, function (string $holder): void {
            $this->components->info('Another session is shipping'.($holder === '' ? '' : " from {$holder}").'. Waiting for it to push.');
        });

        return $waited ? $this->ensureReady() : $branch;
    }

    /**
     * Push a short-lived topic branch, open or reuse its GitHub pull request, and run or point to
     * its PR review.
     */
    private function shipPullRequest(string $trunk, string $branch, int $count, string $review): void
    {
        $repository = $this->gitHubRepository() ?? throw new RuntimeException('The origin remote is not on GitHub, so a pull request cannot be opened.');

        $push = Process::run('git push --quiet --force-with-lease -u origin '.escapeshellarg($branch));

        if ($push->failed()) {
            throw new ShipFailed("The push of branch `{$branch}` failed: ".trim($push->errorOutput()), ShipFailed::PUSH_REFUSED);
        }

        [$prNumber, $prUrl, $created] = $this->openOrFindPullRequest($repository, $trunk, $branch);

        $action = $created ? 'opened' : 'updated';
        $this->components->info("Pushed {$count} ".($count === 1 ? 'commit' : 'commits')." to `{$branch}` and {$action} pull request #{$prNumber}: {$prUrl}");

        if ($review === 'ci') {
            $this->components->info('The pull request review will run in GitHub Actions.');

            return;
        }

        if ($review !== 'now') {
            $this->components->info("Review the pull request when ready: php artisan shipkit:review --pr={$prNumber} --publish");

            return;
        }

        if ($this->call('shipkit:review', ['--pr' => (string) $prNumber, '--publish' => true]) !== self::SUCCESS) {
            $this->components->warn("The pull request stands, but the review did not finish. Run it again: php artisan shipkit:review --pr={$prNumber} --publish");
        }
    }

    /**
     * @return array{0: int, 1: string, 2: bool} [number, url, created]
     */
    private function openOrFindPullRequest(string $repository, string $trunk, string $branch): array
    {
        $existing = Process::run('gh pr view '.escapeshellarg($branch).' --repo '.escapeshellarg($repository).' --json number,url');

        if ($existing->successful()) {
            $decoded = json_decode($existing->output(), true);

            if (is_array($decoded) && is_int($decoded['number'] ?? null) && is_string($decoded['url'] ?? null) && $decoded['url'] !== '') {
                return [$decoded['number'], $decoded['url'], false];
            }
        }

        $created = Process::run('gh pr create --repo '.escapeshellarg($repository).' --base '.escapeshellarg($trunk).' --head '.escapeshellarg($branch).' --fill');

        if ($created->failed()) {
            throw new RuntimeException("Could not open a pull request for `{$branch}`: ".trim($created->errorOutput()));
        }

        $url = trim($created->output());

        if (preg_match('/\/pull\/(\d+)\b/', $url, $match) === 1) {
            return [(int) $match[1], $url, true];
        }

        throw new RuntimeException("GitHub created a pull request for `{$branch}`, but its number could not be read from: {$url}");
    }

    private function ensureGitHubReady(ExecutableFinder $executables): void
    {
        $missing = match (true) {
            $executables->find('gh') === null => 'gh is not installed (https://cli.github.com).',
            $this->gitHubRepository() === null => 'The origin remote is not on GitHub, so a pull request cannot be opened.',
            Process::run('gh auth status')->failed() => 'gh is not signed in: run `gh auth login`.',
            default => null,
        };

        if ($missing !== null) {
            throw new RuntimeException("{$missing} Opening a pull request needs it, so nothing was checked or pushed.");
        }
    }

    /**
     * The branch being shipped: the trunk, or a short-lived local branch whose commits go to it.
     *
     * @throws RuntimeException when HEAD is detached, or the working tree has uncommitted or untracked files
     */
    private function ensureReady(): string
    {
        $branch = trim($this->git('rev-parse --abbrev-ref HEAD', 'reading the current branch'));

        if ($branch === 'HEAD') {
            throw new RuntimeException($this->isRebasing()
                ? 'A rebase is in progress. Resolve its conflicts and run `git rebase --continue`, or undo it with `git rebase --abort`, then ship again.'
                : 'HEAD is detached. Check out the trunk, or a branch, and commit there.');
        }

        $changes = array_filter(explode("\n", $this->git('status --porcelain --untracked-files=all', 'reading the working tree')));
        $untracked = array_filter($changes, fn (string $change): bool => str_starts_with($change, '?? '));

        if (count($changes) > count($untracked)) {
            throw new RuntimeException('The working tree has uncommitted changes. Commit them, or stash them, first: only commits are shipped.');
        }

        if ($untracked !== []) {
            $files = implode(', ', array_map(fn (string $change): string => substr($change, 3), array_slice($untracked, 0, self::LISTED_FILES)));
            $more = count($untracked) > self::LISTED_FILES ? ', and '.(count($untracked) - self::LISTED_FILES).' more' : '';

            throw new RuntimeException("These files are not in git: {$files}{$more}. The checks would pass with them here and fail without them on the trunk. Commit, ignore, or delete them, then ship again.");
        }

        return $branch;
    }

    /**
     * Whether a rebase stopped halfway, which also leaves HEAD detached.
     */
    private function isRebasing(): bool
    {
        $directories = $this->gitOrNull('rev-parse --path-format=absolute --git-path rebase-merge --git-path rebase-apply') ?? '';

        return array_any(explode("\n", trim($directories)), fn (string $directory): bool => is_dir($directory));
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
            Process::run('gh auth status')->failed() => 'gh is not signed in: run `gh auth login`.',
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
     * is a fast-forward. Where it is checked out, that checkout moves with it, unless it has changes.
     */
    private function catchUpTrunk(string $trunk, string $branch): void
    {
        $shipped = "`{$branch}` is fully shipped: delete it, or keep committing on it and ship again today.";

        if (Process::run('git merge-base --is-ancestor '.escapeshellarg($trunk).' HEAD')->successful()) {
            $checkout = (new TrunkCheckout($trunk, $this->withoutLoadedEnvironment()))->moveTo(trim($this->git('rev-parse HEAD', 'reading the pushed commit')));

            if ($checkout !== null) {
                $this->components->info("Moved {$trunk}, checked out in {$checkout['path']}, up to it. {$shipped}");
                array_map($this->components->warn(...), $checkout['notes']);

                return;
            }

            if (Process::run('git branch -f '.escapeshellarg($trunk).' HEAD')->successful()) {
                $this->components->info("Moved {$trunk} up to it. {$shipped}");

                return;
            }
        }

        $this->components->warn("Left the local {$trunk} as it is, because it has commits or changes of its own. New sessions start from that older copy until you run `git pull --rebase origin {$trunk}` there. {$shipped}");
    }

    /**
     * Warn when CI last failed on the trunk: on top of a red trunk, CI cannot show what these
     * commits break. A warning only, since they may be the fix, and any gh failure skips it.
     */
    private function warnAboutRedTrunk(string $trunk): void
    {
        $repository = $this->gitHubRepository();

        if ($repository === null) {
            return;
        }

        try {
            $runs = Process::timeout(15)->run('gh run list --repo '.escapeshellarg($repository).' --workflow tests.yml --branch '.escapeshellarg($trunk).' --event push --status completed --limit 1 --json conclusion,url');
        } catch (ProcessTimedOutException) {
            return;
        }

        $latest = $runs->successful() ? json_decode($runs->output(), true) : null;

        if (in_array(data_get($latest, '0.conclusion'), ['failure', 'timed_out', 'startup_failure'], true)) {
            $url = data_get($latest, '0.url');

            $this->components->warn("The last finished CI run on {$trunk} failed".(is_string($url) ? ": {$url}" : '').'. Unless these commits fix it, get the trunk green first: a red trunk hides what the next push breaks.');
        }
    }

    /**
     * @throws RuntimeException when the commits conflict with the trunk, or its dependencies cannot be installed
     */
    private function rebase(string $trunk): void
    {
        $before = trim($this->git('rev-parse HEAD', 'reading the current commit'));
        $this->git('fetch --quiet origin '.escapeshellarg($trunk), "fetching origin/{$trunk}");

        $rebase = Process::run('git rebase --quiet '.escapeshellarg("origin/{$trunk}"));

        if ($rebase->failed()) {
            Process::run('git rebase --abort');

            throw new ShipFailed("Your commits conflict with origin/{$trunk}, so nothing was shipped and the rebase was undone. Run `git pull --rebase origin {$trunk}`, resolve the conflicts, and ship again.", ShipFailed::CONFLICT);
        }

        $this->installChangedDependencies($before);
    }

    /**
     * Install what the rebase changed in a lock file, so the checks never run on old dependencies.
     *
     * @throws RuntimeException when an install fails
     */
    private function installChangedDependencies(string $before): void
    {
        $changed = explode("\n", trim($this->git("diff --name-only {$before} HEAD -- composer.lock package-lock.json", 'comparing the lock files')));

        foreach (['composer.lock' => 'composer install', 'package-lock.json' => 'npm install'] as $lockFile => $install) {
            if (! in_array($lockFile, $changed, true)) {
                continue;
            }

            $this->components->info("The rebase changed {$lockFile}. Running {$install}.");

            $result = Process::timeout(self::INSTALL_TIMEOUT)->env($this->withoutLoadedEnvironment())->run($install);

            if ($result->failed()) {
                $this->showFailure($result->output(), $result->errorOutput(), 'ship-install.log');

                throw new RuntimeException("`{$install}` failed after the rebase, so nothing was checked or pushed. Run it until it succeeds, then ship again.");
            }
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
     * @throws RuntimeException when a check fails
     */
    private function check(string $trunk): void
    {
        $this->components->info('Running every check (composer ci:check).');
        $this->runCheck('composer ci:check', 'ship-ci-check.log');

        if ($this->call('shipkit:checks', ['range' => "origin/{$trunk}..HEAD"]) !== self::SUCCESS) {
            throw new ShipFailed('These commits weaken a protected test, so nothing was pushed.', ShipFailed::CHECK_FAILED);
        }

        $frontend = $this->git('diff --name-only '.escapeshellarg("origin/{$trunk}..HEAD").' -- '.implode(' ', self::FRONTEND), 'looking for frontend changes');

        if (trim($frontend) !== '') {
            $this->components->info('The frontend changed, so running the browser tests ('.self::BROWSER_TESTS.').');
            $this->runCheck(self::BROWSER_TESTS, 'ship-test-browser.log');
        }
    }

    /**
     * Run one check command, silent when it passes.
     *
     * @throws RuntimeException when it fails, or Chromium is missing
     */
    private function runCheck(string $command, string $log): void
    {
        $result = Process::timeout(self::CHECK_TIMEOUT)->env($this->withoutLoadedEnvironment())->run($command);

        if ($result->successful()) {
            return;
        }

        // Without the Chromium that Playwright wants, every browser test fails, and Pest advises
        // upgrading Playwright, which would change package.json.
        if ($command === self::BROWSER_TESTS && preg_match("/Playwright is outdated|Executable doesn't exist/", $result->output().$result->errorOutput()) === 1) {
            throw new RuntimeException('The browser tests need Chromium, so nothing was pushed. Install it with `npx playwright install --only-shell chromium`, then ship again.');
        }

        $this->showFailure($result->output(), $result->errorOutput(), $log);

        throw new ShipFailed("A check failed (`{$command}`), so nothing was pushed. Fix it, commit, and ship again.", ShipFailed::CHECK_FAILED);
    }

    /**
     * Print the part of a command's output that says what failed, and where the rest is.
     */
    private function showFailure(string $output, string $errorOutput, string $log): void
    {
        $path = storage_path("logs/{$log}");
        File::ensureDirectoryExists(dirname($path));
        File::put($path, $output."\n".$errorOutput);

        $this->line(OutputFormatter::escape(CheckOutput::failure($output, $errorOutput)));
        $this->newLine();
        $this->line("Full output: {$path}");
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

        // A ruleset or hook refuses with "[remote rejected]", which rebasing again would not fix.
        if (preg_match('/^\s*! \[rejected\].*\((?:fetch first|non-fast-forward)\)/m', $push->errorOutput()) === 1) {
            return false;
        }

        throw new ShipFailed("The push to {$trunk} failed: ".trim($push->errorOutput()), ShipFailed::PUSH_REFUSED);
    }
}
