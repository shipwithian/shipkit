<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\IsolatesChildProcesses;
use App\Console\Commands\Concerns\ReadsGitHubRepository;
use App\Console\Commands\Concerns\RunsGit;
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

/**
 * Puts the commits on the trunk, the one way a change reaches it: rebase, run every check with
 * `composer ci:check`, and the browser tests when the frontend changed, and push exactly the commit
 * that was checked. The checks are the gate, so a red check pushes nothing. It works from the trunk
 * itself, which is the usual way, and from a worktree's branch, which is never pushed as a branch.
 * A lock makes sessions in several worktrees of one clone take turns.
 *
 * A push that touches `shipkit.ship.review_paths`, or a migration that could lose data, is then
 * reviewed in a fresh session, as is any push with --review. The review never undoes a push.
 *
 * Exit codes: 0 shipped, or nothing to ship; 1 any other failure, such as uncommitted changes or a
 * missing tool; 2 the commits conflict with the trunk; 3 a check is red; 4 another session held the
 * ship lock too long; 5 the push was refused. Nothing reached the trunk unless it is 0.
 */
#[Signature('shipkit:ship
    {--review : Review the push in a fresh session, whatever it touches}')]
#[Description('Rebase onto the trunk, run every check, and push')]
class ShipCommand extends Command
{
    use IsolatesChildProcesses, ReadsGitHubRepository, RunsGit;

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
     * How many uncommitted files to name before only counting the rest.
     */
    private const int LISTED_FILES = 20;

    private const string BROWSER_TESTS = 'composer test:browser';

    private const string DESTRUCTIVE_SCHEMA_CHANGE = '/->(?:dropColumn|renameColumn|dropSoftDeletes\\w*|dropTimestamps\\w*|dropMorphs|change)\\(|Schema::(?:drop|dropIfExists|rename)\\(/';

    public function handle(ShipLock $lock): int
    {
        $trunk = (string) config('shipkit.workflow.trunk', 'main');

        try {
            $branch = $this->waitForTurn($lock, $this->ensureReady());
            $commit = $this->rebase($trunk);

            if ($this->unpushedCommits($trunk) === 0) {
                $this->components->info("Nothing to ship: {$trunk} has no commits that origin/{$trunk} lacks.");

                return self::SUCCESS;
            }

            $losesData = $this->warnAboutDestructiveMigrations($trunk);
            $this->warnAboutRedTrunk($trunk);
            $this->check($trunk, $commit);
            [$base, $count] = [$this->trunkCommit($trunk), $this->unpushedCommits($trunk)];

            if (! $this->push($trunk, $commit)) {
                $this->components->warn("Someone pushed to {$trunk} first. Rebasing onto their work and checking again.");
                $commit = $this->rebase($trunk);
                $this->check($trunk, $commit);
                [$base, $count] = [$this->trunkCommit($trunk), $this->unpushedCommits($trunk)];

                if (! $this->push($trunk, $commit)) {
                    throw new ShipFailed("{$trunk} moved again while checking. Run shipkit:ship again.", ShipFailed::PUSH_REFUSED);
                }
            }
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return $exception instanceof ShipFailed ? $exception->exitCode : self::FAILURE;
        } finally {
            $lock->release();
        }

        $this->components->info("Pushed {$count} ".($count === 1 ? 'commit' : 'commits')." to {$trunk}. CI runs on it now, and deploys it when every check passes.");

        if ($branch !== $trunk) {
            $this->catchUpTrunk($trunk, $branch, $commit);
        }

        if ($this->option('review') || $losesData || $this->touchesReviewedPaths($base, $commit)) {
            $this->review($base, $commit);
        }

        $this->sayWhatIsNext($commit);

        return self::SUCCESS;
    }

    private function unpushedCommits(string $trunk): int
    {
        return (int) trim($this->git('rev-list --count '.escapeshellarg("origin/{$trunk}..HEAD"), 'counting the commits'));
    }

    private function trunkCommit(string $trunk): string
    {
        return trim($this->git('rev-parse '.escapeshellarg("origin/{$trunk}"), "reading origin/{$trunk}"));
    }

    /**
     * Whether the push changes what the project always wants a second look at, such as sign-in and
     * access. A git failure counts as yes: the review is the safer guess.
     */
    private function touchesReviewedPaths(string $base, string $commit): bool
    {
        $paths = array_values((array) config('shipkit.ship.review_paths', []));

        if ($paths === []) {
            return false;
        }

        return trim($this->gitOrNull("diff --name-only {$base} {$commit} -- ".implode(' ', array_map(escapeshellarg(...), $paths))) ?? 'unknown') !== '';
    }

    private function review(string $base, string $commit): void
    {
        if ($this->call('shipkit:review', ['range' => "{$base}..{$commit}"]) !== self::SUCCESS) {
            $this->components->warn("The push stands, but nobody reviewed it. Try again with: php artisan shipkit:review {$base}..{$commit}");
        }
    }

    /**
     * End on what the agent does now: tell the user, and let CI speak only when it fails.
     */
    private function sayWhatIsNext(string $commit): void
    {
        $url = config('shipkit.workflow.production_url');
        $where = is_string($url) && $url !== '' ? " at {$url}" : '';

        $this->components->info("Tell the user now what changed, where to see it{$where}, and what you checked. Do not wait for CI.");

        if ($this->gitHubRepository() !== null) {
            $this->line('Run this in the background, and speak up only if it fails:');
            $this->line("  sleep 10; gh run watch \"$(gh run list --workflow tests.yml --commit {$commit} --limit 1 --json databaseId --jq '.[0].databaseId')\" --exit-status > /dev/null");
        }
    }

    /**
     * Take the ship lock, so sessions in other worktrees of this clone neither push in between nor
     * check against a trunk that is about to move. A review runs after it is released.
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

        $changes = $this->uncommittedFiles();

        if ($changes !== []) {
            throw new RuntimeException('Only commits are shipped, and the checks would see these files too: '.$this->named($changes).'. Yours? Commit, ignore, or delete them. Not yours? Another session is working in this folder: leave its files alone, run `php artisan shipkit:worktree {name}`, cherry-pick your commits there, and ship from there.');
        }

        return $branch;
    }

    /**
     * @return list<string> the changed and untracked files
     */
    private function uncommittedFiles(): array
    {
        $changes = array_filter(explode("\n", $this->git('status --porcelain --untracked-files=all', 'reading the working tree')));

        return array_values(array_map(fn (string $change): string => substr($change, 3), $changes));
    }

    /**
     * @param  list<string>  $files
     */
    private function named(array $files): string
    {
        $more = count($files) - self::LISTED_FILES;

        return implode(', ', array_slice($files, 0, self::LISTED_FILES)).($more > 0 ? ", and {$more} more" : '');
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
     * After shipping from a branch, move the local trunk up to what was pushed, but only when that
     * is a fast-forward. Where it is checked out, that checkout moves with it, unless it has changes.
     */
    private function catchUpTrunk(string $trunk, string $branch, string $commit): void
    {
        $shipped = "`{$branch}` is fully shipped: delete it, or keep committing on it and ship again today.";

        if (Process::run('git merge-base --is-ancestor '.escapeshellarg($trunk)." {$commit}")->successful()) {
            $checkout = (new TrunkCheckout($trunk, $this->withoutLoadedEnvironment()))->moveTo($commit);

            if ($checkout !== null) {
                $this->components->info("Moved {$trunk}, checked out in {$checkout['path']}, up to it. {$shipped}");
                array_map($this->components->warn(...), $checkout['notes']);

                return;
            }

            if (Process::run('git branch -f '.escapeshellarg($trunk)." {$commit}")->successful()) {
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
     * @return string the commit to check and push
     *
     * @throws RuntimeException when the commits conflict with the trunk, or its dependencies cannot be installed
     */
    private function rebase(string $trunk): string
    {
        $before = trim($this->git('rev-parse HEAD', 'reading the current commit'));
        $this->git('fetch --quiet origin '.escapeshellarg($trunk), "fetching origin/{$trunk}");

        $rebase = Process::run('git rebase --quiet '.escapeshellarg("origin/{$trunk}"));

        if ($rebase->failed()) {
            Process::run('git rebase --abort');

            throw new ShipFailed("Your commits conflict with origin/{$trunk}, so nothing was shipped and the rebase was undone. Run `git pull --rebase origin {$trunk}`, resolve the conflicts, and ship again.", ShipFailed::CONFLICT);
        }

        $this->installChangedDependencies($before);

        return trim($this->git('rev-parse HEAD', 'reading the commit to ship'));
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

    /**
     * Warn about a migration whose up() drops, renames, or changes a column or table. Every push
     * deploys, so the code still running must keep working against the new schema: expand first,
     * contract in a later increment. A warning only, since that later contraction is legitimate,
     * and a git failure skips it.
     *
     * @return bool whether it found one
     */
    private function warnAboutDestructiveMigrations(string $trunk): bool
    {
        $changed = $this->gitOrNull('diff --name-only --diff-filter=AM '.escapeshellarg("origin/{$trunk}..HEAD").' -- database/migrations');

        if ($changed === null) {
            return false;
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

        return $destructive !== [];
    }

    /**
     * @throws RuntimeException when a check fails, or the folder changed while they ran
     */
    private function check(string $trunk, string $commit): void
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

        $this->ensureNothingChanged($commit);
    }

    /**
     * The checks prove one commit, in a folder that held nothing else. Another session working in
     * the same folder could commit or edit while they run.
     *
     * @throws RuntimeException when HEAD or the working tree is not what was checked
     */
    private function ensureNothingChanged(string $commit): void
    {
        $files = $this->uncommittedFiles();

        if (trim($this->git('rev-parse HEAD', 'reading the checked commit')) !== $commit) {
            throw new RuntimeException('Someone committed in this folder while the checks ran, so nothing was pushed: they did not see that commit. Ship again.');
        }

        if ($files !== []) {
            throw new RuntimeException('These files changed while the checks ran, so nothing was pushed: '.$this->named($files).'. If another session is working in this folder, leave its files alone, run `php artisan shipkit:worktree {name}`, cherry-pick your commits there, and ship from there.');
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
     * Push the checked commit, never HEAD, to the trunk; false when the trunk moved since the rebase.
     *
     * @throws RuntimeException when the push fails for another reason
     */
    private function push(string $trunk, string $commit): bool
    {
        $push = Process::run('git push --quiet origin '.escapeshellarg("{$commit}:refs/heads/{$trunk}"));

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
