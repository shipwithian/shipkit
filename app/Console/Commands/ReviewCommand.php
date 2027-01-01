<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ReadsStringOptions;
use App\Console\Commands\Concerns\RunsGit;
use App\Support\Review\IssueSpec;
use App\Support\Review\ReviewContract;
use App\Support\Review\ReviewMaterial;
use App\Support\Review\ReviewRunner;
use App\Support\Review\ReviewRunners;
use App\Support\Review\UsageLimits;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Runs the `review-diff` skill on a range of commits in a fresh, read-only session, which did not
 * write the code, and prints what it found. `shipkit.review.runner` picks the client, Codex by
 * default, with Claude Code as its fallback. `shipkit:ship` runs it after a push that touches
 * sign-in, access, or stored data; run it yourself on any other range.
 */
#[Signature('shipkit:review
    {range? : The commits to review, such as 1a2b3c4..5d6e7f8; the unpushed commits, origin/<trunk>..HEAD, by default}
    {--issue= : The spec issue to review against; read from "Refs #", "Implements #" or "Closes #" in the commit messages by default}')]
#[Description('Review a range of commits with review-diff in a fresh session, and print the findings')]
class ReviewCommand extends Command
{
    use ReadsStringOptions, RunsGit;

    public function handle(ExecutableFinder $executables, ReviewRunners $runners, IssueSpec $issues, UsageLimits $limits): int
    {
        try {
            $chain = $runners->chain();
            $available = $runners->installed($chain, $executables);

            if ($available === []) {
                throw new RuntimeException($runners->missingGuidance($chain));
            }

            [$base, $end] = $this->range();
            $issue = $this->stringOption('issue') ?? $this->specIssue($this->git("log --format=%B {$base}..{$end}", 'reading the commit messages'));
            $material = $this->gatherMaterial($base, $end, $issue, $issues);

            $primary = $chain[0];

            if ($available[0]->name() !== $primary->name()) {
                $this->components->warn("{$primary->label()} ({$primary->binary()}) is not installed; falling back to {$available[0]->label()}.");
            }

            try {
                [$review, $usedRunner] = $this->runWithFallback($limits, $available, $base, $end, $issue, $material->paths, (int) config('shipkit.review.timeout', 600));
            } finally {
                File::deleteDirectory($material->directory);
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

        $this->components->info("Reviewed {$base}..{$end}: {$summary}{$runnerNote}.");

        if (array_filter($review['findings'], fn (array $finding): bool => $finding['severity'] === 'fix-first') !== []) {
            $this->components->warn('Fix the fix-first findings now, before new work, and tell the user about the rest.');
        }

        return self::SUCCESS;
    }

    /**
     * Try each installed runner in priority order, printing an explicit warning with the failure
     * reason before falling back to the next independent runner. One still at its usage limit
     * goes last.
     *
     * @param  non-empty-list<ReviewRunner>  $available
     * @param  array<string, string>  $material
     * @return array{0: array{findings: list<array{severity: string, summary: string}>, report: string}, 1: ReviewRunner}
     */
    private function runWithFallback(UsageLimits $limits, array $available, string $base, string $end, ?string $issue, array $material, int $timeout): array
    {
        $failures = [];
        $count = count($available);
        $gitDirectory = trim($this->gitOrNull('rev-parse --path-format=absolute --git-common-dir') ?? '');
        $preferred = $available[0];
        $available = $limits->limitedLast($gitDirectory, $available);

        if ($available[0] !== $preferred) {
            $this->components->info("{$preferred->label()} is at its usage limit, so starting with {$available[0]->label()}.");
        }

        foreach ($available as $index => $runner) {
            $this->components->info("Reviewing in a fresh read-only {$runner->label()} session. This takes a few minutes.");

            try {
                return [$runner->review($base, $end, $issue, $material, $timeout), $runner];
            } catch (RuntimeException $exception) {
                $limits->record($gitDirectory, $runner, $exception->getMessage());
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
     * and "Resolves" count only when nothing else does: a bug report says less than a spec.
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

        $this->clearAbandonedMaterial();
        $directory = storage_path(ReviewContract::MATERIAL_DIRECTORY.'/'.Str::uuid());
        File::makeDirectory($directory, 0755, true);

        $paths = [];

        foreach ($files as $name => $contents) {
            file_put_contents("{$directory}/{$name}", $contents);
            $paths[$name] = substr("{$directory}/{$name}", strlen(base_path()) + 1);
        }

        return new ReviewMaterial($directory, $paths, $unreadableIssue, $unreadableReason);
    }

    /**
     * Delete the folders of reviews that were killed before they could clean up: any older than a
     * day, so a review running now keeps its own. It reads the real clock, as file times do: a test
     * that moves the app's clock ahead would otherwise delete the folder of a test running beside it.
     */
    private function clearAbandonedMaterial(): void
    {
        foreach (glob(storage_path(ReviewContract::MATERIAL_DIRECTORY.'/*'), GLOB_ONLYDIR) ?: [] as $directory) {
            if ((int) @filemtime($directory) < time() - 86400) {
                File::deleteDirectory($directory);
            }
        }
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
}
