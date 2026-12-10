<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ReadsGitHubRepository;
use App\Console\Commands\Concerns\ReadsStringOptions;
use App\Console\Commands\Concerns\RunsGit;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Runs the `review-diff` skill on a range of commits in a fresh, read-only Claude Code session,
 * which did not write the code. The review is feedback, not a gate: `shipkit:ship` runs it right
 * after a push, and the findings are fixed in the next small increment. With --publish it records
 * a `shipkit/review` commit status on the range's last commit and files the findings, if any, as
 * one GitHub issue labelled `review`.
 */
#[Signature('shipkit:review
    {range? : The commits to review, such as 1a2b3c4..5d6e7f8; the unpushed commits, origin/<trunk>..HEAD, by default}
    {--issue= : The spec issue to review against; read from "Refs #", "Implements #" or "Closes #" in the commit messages by default}
    {--publish : Set the shipkit/review status on the last commit, and file the findings as a review issue}')]
#[Description('Review a range of commits with review-diff in a fresh session, and optionally publish the findings to GitHub')]
class ReviewCommand extends Command
{
    use ReadsGitHubRepository, ReadsStringOptions, RunsGit;

    public const string STATUS_CONTEXT = 'shipkit/review';

    public const string ISSUE_MARKER = '<!-- shipkit:review -->';

    /**
     * The label of the issues the findings are filed in; `shipkit:doctor --fix` creates it.
     */
    public const string ISSUE_LABEL = 'review';

    /**
     * How much a finding matters. `fix-first` is a weakened or removed check, test, or guidance,
     * or a broken invariant: the next increment fixes or reverts it before anything else.
     */
    public const array SEVERITIES = ['fix-first', 'fix-next', 'note'];

    /**
     * What the reviewer session may do: read files and spawn the two reviewers. The command gathers
     * the diff, the commits, and the spec itself and hands them over as files, so neither the
     * session nor its reviewers needs a shell, which sub-agents of a headless session are not
     * reliably allowed.
     */
    public const string ALLOWED_TOOLS = 'Read Glob Grep Agent Skill';

    /**
     * Where the material for one review is written, inside the project's gitignored cache.
     */
    public const string MATERIAL_DIRECTORY = 'framework/cache/shipkit-review';

    public function handle(ExecutableFinder $executables): int
    {
        try {
            $programs = ['claude' => 'https://code.claude.com'] + ($this->option('publish') ? ['gh' => 'https://cli.github.com'] : []);

            foreach ($programs as $program => $site) {
                if ($executables->find($program) === null) {
                    throw new RuntimeException("{$program} is not installed; shipkit:review needs it. Install it from {$site}.");
                }
            }

            $repository = $this->option('publish')
                ? ($this->gitHubRepository() ?? throw new RuntimeException('The origin remote is not on GitHub, so there is nowhere to publish the review.'))
                : null;

            [$base, $end] = $this->range();
            $issue = $this->stringOption('issue') ?? $this->specIssue($this->git("log --format=%B {$base}..{$end}", 'reading the commit messages'));
            $material = $this->gatherMaterial($base, $end, $issue);

            try {
                $review = $this->review($base, $end, $issue, $material);
            } finally {
                $this->clearMaterial();
            }
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->line($review['report']);
        $this->newLine();

        $summary = $this->summary($review['findings']);

        if ($repository === null) {
            $this->components->info("Reviewed {$base}..{$end}: {$summary}.");

            return self::SUCCESS;
        }

        try {
            $issueUrl = $this->publish($repository, $base, $end, $review);
        } catch (RuntimeException $exception) {
            $this->components->error('Not published: '.$exception->getMessage()." The review found {$summary}; run it again with --publish.");

            return self::FAILURE;
        }

        $this->components->info("Reviewed {$base}..{$end}: {$summary}. Set ".self::STATUS_CONTEXT.' on '.substr($end, 0, 7).($issueUrl === null ? '.' : ", and filed the findings: {$issueUrl}"));

        if ($issueUrl !== null) {
            $this->components->warn('Fix these in the next increment, before new work.');
        }

        return self::SUCCESS;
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
     *
     * @return array<string, string> file name => path relative to the project
     */
    private function gatherMaterial(string $base, string $end, ?string $issue): array
    {
        $files = [
            'diff.patch' => $this->git("diff {$base} {$end}", 'reading the diff'),
            'commits.txt' => $this->git("log --format='%h %s%n%n%b' {$base}..{$end}", 'reading the commits'),
            'changed-files.txt' => $this->git("diff --name-only {$base} {$end}", 'listing the changed files'),
        ];

        if ($issue !== null) {
            $files['spec.md'] = Process::run('gh issue view '.escapeshellarg($issue).' --comments')->output() ?: "Issue #{$issue} could not be read.\n";
        }

        $directory = storage_path(self::MATERIAL_DIRECTORY);
        $this->clearMaterial();
        mkdir($directory, 0755, true);

        $paths = [];

        foreach ($files as $name => $contents) {
            file_put_contents("{$directory}/{$name}", $contents);
            $paths[$name] = substr("{$directory}/{$name}", strlen(base_path()) + 1);
        }

        return $paths;
    }

    private function clearMaterial(): void
    {
        $directory = storage_path(self::MATERIAL_DIRECTORY);

        foreach (glob("{$directory}/*") ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($directory);
    }

    /**
     * @param  array<string, string>  $material
     * @return array{findings: list<array{severity: string, summary: string}>, report: string}
     */
    private function review(string $base, string $end, ?string $issue, array $material): array
    {
        $spec = $issue === null
            ? 'There is no spec issue; say so on the Spec axis.'
            : "The spec is GitHub issue #{$issue}, saved in {$material['spec.md']}.";

        $prompt = implode(' ', [
            "Run the review-diff skill on the commits {$base}..{$end}, which are already on the trunk or about to be.",
            "The material is already gathered, so skip the skill's git and gh commands: the diff is {$material['diff.patch']}, the commits with their messages {$material['commits.txt']}, and the changed files {$material['changed-files.txt']}.",
            $spec,
            'You are the independent review: you did not write this code.',
            'Spawn the shipkit-standards-reviewer and shipkit-spec-reviewer agents with the Agent tool, in the foreground, as the skill says. Give each the paths of the material files to read instead of commands to run, and report what they find; never review the diff yourself in their place.',
            'The review is feedback, not approval: it never blocks a push, and the tests prove correctness. Report what the skill says the review is for.',
            'Do not edit, stage, commit, push, or comment; this command publishes your result.',
            'Return the full report, as markdown, in `report`, and every finding in `findings`, each with a one-line `summary` that names the file, and a `severity`: fix-first for a weakened or removed check, test, or guidance, or a broken invariant; fix-next for anything else to change; note for a remark that needs no change. An empty `findings` means nothing to change.',
        ]);

        $schema = (string) json_encode([
            'type' => 'object',
            'properties' => [
                'findings' => ['type' => 'array', 'items' => [
                    'type' => 'object',
                    'properties' => [
                        'severity' => ['type' => 'string', 'enum' => self::SEVERITIES],
                        'summary' => ['type' => 'string'],
                    ],
                    'required' => ['severity', 'summary'],
                ]],
                'report' => ['type' => 'string'],
            ],
            'required' => ['findings', 'report'],
        ]);

        $this->components->info('Reviewing in a fresh read-only session. This takes a few minutes.');

        $result = Process::timeout((int) config('shipkit.review.timeout', 1800))->run(implode(' ', [
            'claude -p '.escapeshellarg($prompt),
            '--output-format json',
            '--json-schema '.escapeshellarg($schema),
            '--permission-mode dontAsk',
            '--allowedTools '.escapeshellarg(self::ALLOWED_TOOLS),
            '--model '.escapeshellarg((string) config('shipkit.review.model', 'sonnet')),
            '--effort '.escapeshellarg((string) config('shipkit.review.effort', 'low')),
            '--no-session-persistence',
        ]));

        $output = json_decode($result->output(), true);
        $review = is_array($output) ? ($output['structured_output'] ?? json_decode((string) ($output['result'] ?? ''), true)) : null;

        if ($result->failed() || ! is_array($review) || ! is_array($review['findings'] ?? null) || ! is_string($review['report'] ?? null)) {
            $reason = is_array($output) && is_string($output['result'] ?? null) ? $output['result'] : trim($result->errorOutput());

            throw new RuntimeException('The reviewer gave no result. '.($reason === '' ? 'Run it again.' : $reason));
        }

        $findings = [];

        foreach ($review['findings'] as $finding) {
            if (is_array($finding) && in_array($finding['severity'] ?? null, self::SEVERITIES, true) && is_string($finding['summary'] ?? null)) {
                $findings[] = ['severity' => (string) $finding['severity'], 'summary' => $finding['summary']];
            }
        }

        return ['findings' => $findings, 'report' => $review['report']];
    }

    /**
     * File the findings as one review issue when there are any, and set the commit status. The
     * status is set even when GitHub refuses the issue, so the commit still records its review.
     *
     * @param  array{findings: list<array{severity: string, summary: string}>, report: string}  $review
     * @return string|null the issue's URL, or null when there was nothing to file
     */
    private function publish(string $repository, string $base, string $end, array $review): ?string
    {
        $toChange = array_values(array_filter($review['findings'], fn (array $finding): bool => $finding['severity'] !== 'note'));
        $fixFirst = array_filter($toChange, fn (array $finding): bool => $finding['severity'] === 'fix-first') !== [];
        $issueUrl = null;
        $issueRefused = null;

        if ($toChange !== []) {
            $short = substr($end, 0, 7);
            $body = implode("\n\n", [
                self::ISSUE_MARKER,
                'Findings from reviewing `'.substr($base, 0, 7)."..{$short}` in a fresh session that did not write the code. Fix them in the next increment, before new work, and close this issue from that commit (\"Fixes #<this issue>\").",
                implode("\n", array_map(fn (array $finding): string => "- [ ] **{$finding['severity']}:** {$finding['summary']}", $toChange)),
                "<details><summary>Full report</summary>\n\n{$review['report']}\n\n</details>",
                '_Filed by `php artisan shipkit:review --publish`._',
            ]);

            $file = tempnam(sys_get_temp_dir(), 'shipkit-review-');
            file_put_contents((string) $file, $body);

            try {
                $issueUrl = trim($this->gh('gh issue create --repo '.escapeshellarg($repository).' --label '.self::ISSUE_LABEL.' --title '.escapeshellarg("Review findings for {$short}").' --body-file '.escapeshellarg((string) $file), 'filing the review issue'));
            } catch (RuntimeException $exception) {
                $issueRefused = $exception;
            } finally {
                @unlink((string) $file);
            }
        }

        $state = $fixFirst ? 'failure' : 'success';
        $description = $this->summary($review['findings']);

        $this->gh("gh api repos/{$repository}/statuses/{$end} -f state={$state} -f context=".self::STATUS_CONTEXT.' -f '.escapeshellarg("description=Reviewed: {$description}").($issueUrl === null ? '' : ' -f '.escapeshellarg("target_url={$issueUrl}")), 'setting the '.self::STATUS_CONTEXT.' status');

        if ($issueRefused !== null) {
            throw $issueRefused;
        }

        return $issueUrl;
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
