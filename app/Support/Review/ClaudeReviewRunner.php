<?php

namespace App\Support\Review;

use App\Console\Commands\ReviewCommand;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Runs the `review-diff` skill in a fresh, read-only Claude Code session that spawns the
 * `shipkit-standards-reviewer` and `shipkit-spec-reviewer` sub-agents.
 */
class ClaudeReviewRunner implements ReviewRunner
{
    public function name(): string
    {
        return 'claude';
    }

    public function binary(): string
    {
        return 'claude';
    }

    public function label(): string
    {
        return 'Claude Code';
    }

    public function installSite(): string
    {
        return 'https://code.claude.com';
    }

    /**
     * @param  array<string, string>  $material
     * @return array{findings: list<array{severity: string, summary: string}>, report: string}
     */
    public function review(string $base, string $end, ?string $issue, array $material, int $timeout): array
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
                        'severity' => ['type' => 'string', 'enum' => ReviewCommand::SEVERITIES],
                        'summary' => ['type' => 'string'],
                    ],
                    'required' => ['severity', 'summary'],
                ]],
                'report' => ['type' => 'string'],
            ],
            'required' => ['findings', 'report'],
        ]);

        $result = Process::timeout($timeout)->run(implode(' ', [
            'claude -p '.escapeshellarg($prompt),
            '--output-format json',
            '--json-schema '.escapeshellarg($schema),
            '--permission-mode dontAsk',
            '--allowedTools '.escapeshellarg(ReviewCommand::ALLOWED_TOOLS),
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
            if (is_array($finding) && in_array($finding['severity'] ?? null, ReviewCommand::SEVERITIES, true) && is_string($finding['summary'] ?? null)) {
                $findings[] = ['severity' => (string) $finding['severity'], 'summary' => $finding['summary']];
            }
        }

        return ['findings' => $findings, 'report' => $review['report']];
    }
}
