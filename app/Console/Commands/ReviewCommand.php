<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ReadsGitHubRepository;
use App\Console\Commands\Concerns\ReadsStringOptions;
use App\Console\Commands\Concerns\RunsGit;
use App\Support\Review\IssueSpec;
use App\Support\Review\ReviewContract;
use App\Support\Review\ReviewMaterial;
use App\Support\Review\ReviewRunner;
use App\Support\Review\ReviewRunners;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Runs the `review-diff` skill on a range of commits in a fresh, read-only session (configured by
 * `shipkit.review.runner`, defaulting to Codex with Claude Code as fallback), which did not write the code. The review is
 * feedback, not a gate: `shipkit:ship` runs it right after a push, and the findings are fixed in
 * the next small increment. With --publish it records a `shipkit/review` commit status on the
 * range's last commit and files the findings, if any, as one GitHub issue labelled `review`.
 */
#[Signature('shipkit:review
    {range? : The commits to review, such as 1a2b3c4..5d6e7f8; the unpushed commits, origin/<trunk>..HEAD, by default}
    {--pr= : Review a GitHub pull request by number; with --publish, posts findings as a PR comment instead of a review issue}
    {--issue= : The spec issue to review against; read from "Refs #", "Implements #" or "Closes #" in the commit messages by default}
    {--publish : Set the shipkit/review status on the last commit, and file the findings as a review issue (or PR comment with --pr)}')]
#[Description('Review a range of commits with review-diff in a fresh session, and optionally publish the findings to GitHub')]
class ReviewCommand extends Command
{
    use ReadsGitHubRepository, ReadsStringOptions, RunsGit;

    public const string STATUS_CONTEXT = 'shipkit/review';

    public const int STATUS_DESCRIPTION_LIMIT = 140;

    public const string ISSUE_MARKER = '<!-- shipkit:review -->';

    /**
     * The label of the issues the findings are filed in; `shipkit:doctor --fix` creates it.
     */
    public const string ISSUE_LABEL = 'review';

    private bool $statusRefused = false;

    /**
     * The hidden line of a pull request's review comment naming the commit it reviewed, which
     * `shipkit:review-audit` accepts in place of the status a cloud session may not set.
     */
    public static function headMarker(string $sha): string
    {
        return "<!-- shipkit:review head={$sha} -->";
    }

    public function handle(ExecutableFinder $executables, ReviewRunners $runners, IssueSpec $issues): int
    {
        $this->statusRefused = false;

        try {
            $pullRequest = $this->pullRequestOption();
            $chain = $runners->chain();
            $available = $runners->installed($chain, $executables);

            if ($available === []) {
                throw new RuntimeException($runners->missingGuidance($chain));
            }

            $needsGitHub = (bool) $this->option('publish') || $pullRequest !== null;

            if ($needsGitHub && $executables->find('gh') === null) {
                throw new RuntimeException('gh is not installed; shipkit:review needs it. Install it from https://cli.github.com.');
            }

            $repository = $needsGitHub
                ? ($this->gitHubRepository() ?? throw new RuntimeException($pullRequest !== null
                    ? 'The origin remote is not on GitHub, so pull requests cannot be reviewed.'
                    : 'The origin remote is not on GitHub, so there is nowhere to publish the review.'))
                : null;

            [$base, $end] = $pullRequest !== null
                ? $this->pullRequestRange((string) $repository, $pullRequest)
                : $this->range();
            $issue = $this->stringOption('issue') ?? $this->specIssue($this->git("log --format=%B {$base}..{$end}", 'reading the commit messages'));
            $material = $this->gatherMaterial($base, $end, $issue, $issues);

            $primary = $chain[0];

            if ($available[0]->name() !== $primary->name()) {
                $this->components->warn("{$primary->label()} ({$primary->binary()}) is not installed; falling back to {$available[0]->label()}.");
            }

            try {
                [$review, $usedRunner] = $this->runWithFallback($available, $base, $end, $issue, $material->paths, (int) config('shipkit.review.timeout', 1800));
            } finally {
                $this->clearMaterial();
            }
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->line($review['report']);
        $this->newLine();

        if ($material->unreadableIssue !== null) {
            $this->components->warn($this->unreadableSpecWarning($material->unreadableIssue, $material->unreadableReason));
        }

        $summary = $this->summary($review['findings']);
        $runnerNote = $usedRunner->name() === $primary->name() ? '' : " (via {$usedRunner->label()})";

        if (! $this->option('publish')) {
            $this->components->info("Reviewed {$base}..{$end}: {$summary}{$runnerNote}.");

            return self::SUCCESS;
        }

        try {
            $publishedUrl = $this->publish((string) $repository, $base, $end, $review, $material->unreadableIssue, $pullRequest);
        } catch (RuntimeException $exception) {
            $this->components->error('Not published: '.$exception->getMessage()." The review found {$summary}; run it again with --publish.");

            return self::FAILURE;
        }

        $publishedSuffix = match (true) {
            $publishedUrl === null => '.',
            $pullRequest !== null => ", and commented on pull request #{$pullRequest}: {$publishedUrl}",
            default => ", and filed the findings: {$publishedUrl}",
        };

        $status = ($this->statusRefused ? 'Could not set ' : 'Set ').self::STATUS_CONTEXT.' on '.substr($end, 0, 7);
        $this->components->info("Reviewed {$base}..{$end}: {$summary}{$runnerNote}. {$status}{$publishedSuffix}");

        if ($this->statusRefused) {
            $this->components->warn('GitHub refused the '.self::STATUS_CONTEXT.' status, as it does in a cloud session. The review itself is done.');
        }

        if ($publishedUrl !== null && $pullRequest === null) {
            $this->components->warn('Fix these in the next increment, before new work.');
        }

        return self::SUCCESS;
    }

    /**
     * Try each installed runner in priority order, printing an explicit warning with the failure
     * reason before falling back to the next independent runner.
     *
     * @param  non-empty-list<ReviewRunner>  $available
     * @param  array<string, string>  $material
     * @return array{0: array{findings: list<array{severity: string, summary: string}>, report: string}, 1: ReviewRunner}
     */
    private function runWithFallback(array $available, string $base, string $end, ?string $issue, array $material, int $timeout): array
    {
        $failures = [];
        $count = count($available);

        foreach ($available as $index => $runner) {
            $this->components->info("Reviewing in a fresh read-only {$runner->label()} session. This takes a few minutes.");

            try {
                return [$runner->review($base, $end, $issue, $material, $timeout), $runner];
            } catch (RuntimeException $exception) {
                $failures[] = "{$runner->label()}: {$exception->getMessage()}";

                if ($index + 1 < $count) {
                    $next = $available[$index + 1];
                    $this->components->warn("{$runner->label()} failed ({$exception->getMessage()}); falling back to {$next->label()}.");
                }
            }
        }

        if (count($failures) === 1) {
            throw new RuntimeException($failures[0]);
        }

        throw new RuntimeException('Every configured review runner failed. '.implode(' | ', $failures));
    }

    private function pullRequestOption(): ?int
    {
        $pr = $this->stringOption('pr');

        if ($pr === null) {
            return null;
        }

        if ($this->stringOption('range') !== null) {
            throw new RuntimeException('Pass either a commit range or --pr, not both.');
        }

        if (! ctype_digit($pr)) {
            throw new RuntimeException("--pr must be a pull request number; got \"{$pr}\".");
        }

        return (int) $pr;
    }

    /**
     * Resolve a pull request's base and head commit SHAs, fetching them when not present locally
     * (such as a pull request opened from a fork).
     *
     * @return array{0: string, 1: string}
     */
    private function pullRequestRange(string $repository, int $pr): array
    {
        $raw = $this->gh("gh api repos/{$repository}/pulls/{$pr} --jq ".escapeshellarg('{base: .base.sha, head: .head.sha}'), "reading pull request #{$pr}");
        $decoded = json_decode($raw, true);

        if (! is_array($decoded) || ! is_string($decoded['base'] ?? null) || ! is_string($decoded['head'] ?? null) || $decoded['base'] === '' || $decoded['head'] === '') {
            throw new RuntimeException("GitHub did not return base and head commits for pull request #{$pr}.");
        }

        $base = $decoded['base'];
        $head = $decoded['head'];

        if (Process::run('git cat-file -e '.escapeshellarg("{$base}^{commit}"))->failed()) {
            $this->git('fetch --quiet origin '.escapeshellarg($base), "fetching base commit {$base}");
        }

        if (Process::run('git cat-file -e '.escapeshellarg("{$head}^{commit}"))->failed()) {
            $this->git('fetch --quiet origin '.escapeshellarg("pull/{$pr}/head"), "fetching pull request #{$pr}");
        }

        if ((int) trim($this->git("rev-list --count {$base}..{$head}", "counting the commits in pull request #{$pr}")) === 0) {
            throw new RuntimeException("There are no commits to review in pull request #{$pr}.");
        }

        return [$base, $head];
    }

    /**
     * The first and last commit of the range, as full SHAs.
     *
     * @return array{0: string, 1: string}
     *
     * @throws RuntimeException when the range names no commits, or its start is not an ancestor of its end
     */
    private function range(): array
    {
        $range = $this->stringOption('range');

        if ($range === null) {
            $trunk = (string) config('shipkit.workflow.trunk', 'main');
            $this->git('fetch --quiet origin '.escapeshellarg($trunk), "fetching origin/{$trunk} to compare with");
            $range = "origin/{$trunk}..HEAD";
        }

        $ends = explode('..', $range, 2);

        if (count($ends) !== 2 || $ends[0] === '' || str_starts_with($ends[1], '.')) {
            throw new RuntimeException("The range takes the form <from>..<to>, such as 1a2b3c4..5d6e7f8; got \"{$range}\".");
        }

        $to = $ends[1] === '' ? 'HEAD' : $ends[1];
        $base = trim($this->git('rev-parse --verify '.escapeshellarg($ends[0].'^{commit}'), "finding {$ends[0]}"));
        $end = trim($this->git('rev-parse --verify '.escapeshellarg($to.'^{commit}'), "finding {$to}"));

        // Run directly, not through git(): a failed exit is the answer here, not an error.
        if (Process::run("git merge-base --is-ancestor {$base} {$end}")->failed()) {
            throw new RuntimeException("{$ends[0]} is not an ancestor of {$to}, so the diff would run backwards and show {$to}'s own work as removed. Rebase onto {$ends[0]} first, or review from their merge base: git merge-base {$ends[0]} {$to}.");
        }

        if ((int) trim($this->git("rev-list --count {$base}..{$end}", 'counting the commits')) === 0) {
            throw new RuntimeException("There are no commits to review in {$range}.");
        }

        return [$base, $end];
    }

    /**
     * The issue the commits implement, from "Refs #41", "Implements #41" or "Closes #41". "Fixes"
     * and "Resolves" count only when nothing else does, because an increment that fixes a review
     * issue usually refers to its ticket as well, and the ticket is the spec.
     */
    private function specIssue(string $messages): ?string
    {
        foreach (['refs|implements|closes', 'fixes|resolves'] as $keywords) {
            if (preg_match("/\\b(?:{$keywords})(?:\\s+(?:spec|issue))?\\s+#(\\d+)/i", $messages, $match)) {
                return $match[1];
            }
        }

        return null;
    }

    /**
     * Write the diff, the commits with their messages, the changed files, and the spec where the
     * reviewers can read them, so they need no shell.
     */
    private function gatherMaterial(string $base, string $end, ?string $issue, IssueSpec $issues): ReviewMaterial
    {
        $files = [
            'diff.patch' => $this->git("diff {$base} {$end}", 'reading the diff'),
            'commits.txt' => $this->git("log --format='%h %s%n%n%b' {$base}..{$end}", 'reading the commits'),
            'changed-files.txt' => $this->git("diff --name-only {$base} {$end}", 'listing the changed files'),
        ];

        $unreadableIssue = null;
        $unreadableReason = null;

        if ($issue !== null) {
            $spec = $issues->fetch($issue);
            $files['spec.md'] = $spec->contents;

            if (! $spec->readable) {
                $unreadableIssue = $issue;
                $unreadableReason = $spec->reason;
            }
        }

        $directory = storage_path(ReviewContract::MATERIAL_DIRECTORY);
        $this->clearMaterial();
        mkdir($directory, 0755, true);

        $paths = [];

        foreach ($files as $name => $contents) {
            file_put_contents("{$directory}/{$name}", $contents);
            $paths[$name] = substr("{$directory}/{$name}", strlen(base_path()) + 1);
        }

        return new ReviewMaterial($paths, $unreadableIssue, $unreadableReason);
    }

    private function clearMaterial(): void
    {
        $directory = storage_path(ReviewContract::MATERIAL_DIRECTORY);

        foreach (glob("{$directory}/*") ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($directory);
    }

    /**
     * File the findings as one review issue (or a PR comment with `--pr`) when there are any, and
     * set the commit status. The status is set even when GitHub refuses the issue or comment, so
     * the commit still records its review.
     *
     * @param  array{findings: list<array{severity: string, summary: string}>, report: string}  $review
     * @return string|null the issue or comment URL, or null when there was nothing to file
     */
    private function publish(string $repository, string $base, string $end, array $review, ?string $unreadableIssue, ?int $pullRequest): ?string
    {
        $toChange = array_values(array_filter($review['findings'], fn (array $finding): bool => $finding['severity'] !== 'note'));
        $fixFirst = array_filter($toChange, fn (array $finding): bool => $finding['severity'] === 'fix-first') !== [];
        $publishedUrl = null;
        $publishRefused = null;

        if ($toChange !== []) {
            $short = substr($end, 0, 7);
            $intro = $pullRequest !== null
                ? 'Findings from reviewing `'.substr($base, 0, 7)."..{$short}` for pull request #{$pullRequest} in a fresh session that did not write the code."
                : 'Findings from reviewing `'.substr($base, 0, 7)."..{$short}` in a fresh session that did not write the code. Fix them in the next increment, before new work, and close this issue from that commit (\"Fixes #<this issue>\").";
            $footer = $pullRequest !== null
                ? "_Filed by `php artisan shipkit:review --pr={$pullRequest} --publish`._"
                : '_Filed by `php artisan shipkit:review --publish`._';

            $body = implode("\n\n", array_filter([
                self::ISSUE_MARKER,
                $pullRequest === null ? null : self::headMarker($end),
                $intro,
                $unreadableIssue === null ? null : "> [!WARNING]\n> ".$this->unreadableSpecWarning($unreadableIssue),
                implode("\n", array_map(fn (array $finding): string => "- [ ] **{$finding['severity']}:** {$finding['summary']}", $toChange)),
                "<details><summary>Full report</summary>\n\n{$review['report']}\n\n</details>",
                $footer,
            ]));

            $file = tempnam(sys_get_temp_dir(), 'shipkit-review-');
            file_put_contents((string) $file, $body);

            try {
                if ($pullRequest !== null) {
                    $publishedUrl = $this->commentOnPullRequest($repository, $pullRequest, $body);
                } else {
                    $assignee = $this->resolveAssignee($repository, $end);
                    $createCommand = 'gh issue create --repo '.escapeshellarg($repository).' --label '.self::ISSUE_LABEL.' --title '.escapeshellarg("Review findings for {$short}").' --body-file '.escapeshellarg((string) $file);
                    $publishedUrl = $this->createReviewIssue($createCommand, $assignee);
                }
            } catch (RuntimeException $exception) {
                $publishRefused = $exception;
            } finally {
                @unlink((string) $file);
            }
        }

        $state = $fixFirst ? 'failure' : 'success';
        $statusDescription = $this->statusDescription($this->summary($review['findings']), $unreadableIssue);

        // GitHub mirrors PR head commits (including forks) under refs/pull/{n}/head in the base
        // repository and displays statuses posted there; maintainers cannot write to a fork repo.
        try {
            $this->gh("gh api repos/{$repository}/statuses/{$end} -f state={$state} -f context=".self::STATUS_CONTEXT.' -f '.escapeshellarg("description={$statusDescription}").($publishedUrl === null ? '' : ' -f '.escapeshellarg("target_url={$publishedUrl}")), 'setting the '.self::STATUS_CONTEXT.' status');
        } catch (RuntimeException $exception) {
            // A cloud session may not set statuses, so a comment on the pull request records the review.
            if ($pullRequest === null || $publishRefused !== null) {
                throw $exception;
            }

            $publishedUrl ??= $this->commentOnPullRequest($repository, $pullRequest, implode("\n\n", [
                self::ISSUE_MARKER,
                self::headMarker($end),
                'Reviewed `'.substr($base, 0, 7).'..'.substr($end, 0, 7).'` in a fresh session that did not write the code: '.$this->summary($review['findings']).'.',
                "<details><summary>Full report</summary>\n\n{$review['report']}\n\n</details>",
            ]));

            $this->statusRefused = true;
        }

        if ($publishRefused !== null) {
            throw $publishRefused;
        }

        return $publishedUrl;
    }

    private function commentOnPullRequest(string $repository, int $pullRequest, string $body): string
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'shipkit-review-');
        file_put_contents($file, $body);

        try {
            return trim($this->gh("gh api repos/{$repository}/issues/{$pullRequest}/comments -F ".escapeshellarg("body=@{$file}").' --jq .html_url', "commenting on pull request #{$pullRequest}"));
        } finally {
            @unlink($file);
        }
    }

    private function statusDescription(string $summary, ?string $unreadableIssue): string
    {
        $prefix = 'Reviewed: ';
        $suffix = $unreadableIssue === null ? '' : " (spec #{$unreadableIssue} unreadable)";
        $available = self::STATUS_DESCRIPTION_LIMIT - mb_strlen($prefix) - mb_strlen($suffix);

        if ($available <= 3) {
            $full = "{$prefix}{$summary}{$suffix}";

            return mb_strlen($full) > self::STATUS_DESCRIPTION_LIMIT
                ? mb_substr($full, 0, self::STATUS_DESCRIPTION_LIMIT - 3).'...'
                : $full;
        }

        if (mb_strlen($summary) > $available) {
            $summary = mb_substr($summary, 0, $available - 3).'...';
        }

        return "{$prefix}{$summary}{$suffix}";
    }

    private function unreadableSpecWarning(string $issue, ?string $reason = null): string
    {
        $detail = $reason === null ? '' : " ({$reason})";

        return "Spec issue #{$issue} could not be read{$detail}; this review checked commit messages instead of the spec.";
    }

    /**
     * @param  list<array{severity: string, summary: string}>  $findings
     */
    private function summary(array $findings): string
    {
        if ($findings === []) {
            return 'no findings';
        }

        $counts = array_count_values(array_column($findings, 'severity'));

        return implode(', ', array_map(fn (string $severity): string => "{$counts[$severity]} {$severity}", array_keys($counts)));
    }

    /**
     * Resolve who should own the review issue: the pushed commit's GitHub author first (works
     * locally and in CI), falling back to `@me` locally when the commit email is unlinked.
     */
    private function resolveAssignee(string $repository, string $end): ?string
    {
        $author = Process::run("gh api repos/{$repository}/commits/{$end} --jq .author.login");

        if ($author->successful()) {
            $login = trim($author->output());

            if ($login !== '' && $login !== 'null') {
                return $login;
            }
        }

        return getenv('GITHUB_ACTIONS') === false ? '@me' : null;
    }

    private function createReviewIssue(string $baseCommand, ?string $assignee): string
    {
        if ($assignee === null) {
            return trim($this->gh($baseCommand, 'filing the review issue'));
        }

        try {
            return trim($this->gh($baseCommand.' --assignee '.escapeshellarg($assignee), 'filing the review issue'));
        } catch (RuntimeException $exception) {
            if (! str_contains(strtolower($exception->getMessage()), 'assignee') && ! str_contains(strtolower($exception->getMessage()), 'could not assign')) {
                throw $exception;
            }

            $this->components->warn("Could not assign the review issue to {$assignee}; filing it unassigned.");

            return trim($this->gh($baseCommand, 'filing the review issue'));
        }
    }

    /**
     * Run a gh command, and fail with what it was doing when GitHub refuses it.
     */
    private function gh(string $command, string $doing): string
    {
        $result = Process::run($command);

        if ($result->failed()) {
            throw new RuntimeException("GitHub refused {$doing}: ".trim($result->errorOutput()));
        }

        return $result->output();
    }
}
