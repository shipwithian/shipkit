<?php

namespace App\Support\Review;

use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Runs the `review-diff` skill in a fresh, read-only Claude Code session that spawns the
 * `shipkit-standards-reviewer` and `shipkit-spec-reviewer` sub-agents.
 */
class ClaudeReviewRunner implements ReviewRunner
{
    /**
     * What the reviewer session may do: read files and spawn the two reviewers. The command gathers
     * the diff, the commits, and the spec itself and hands them over as files, so neither the
     * session nor its reviewers needs a shell, which sub-agents of a headless session are not
     * reliably allowed.
     */
    public const string ALLOWED_TOOLS = 'Read Glob Grep Agent Skill';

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

    public function apiKeySecret(): string
    {
        return 'ANTHROPIC_API_KEY';
    }

    /**
     * @param  array<string, string>  $material
     * @return array{findings: list<array{severity: string, summary: string}>, report: string}
     */
    public function review(string $base, string $end, ?string $issue, array $material, int $timeout): array
    {
        $spec = $issue === null
            ? "There is no spec issue; have the Spec reviewer compare the diff against the commit messages in {$material['commits.txt']}."
            : "The spec is GitHub issue #{$issue}, saved in {$material['spec.md']}.";

        $prompt = implode(' ', [
            "Run the review-diff skill on the commits {$base}..{$end}, which are already on the trunk or about to be.",
            "The material is already gathered, so skip the skill's git and gh commands: the diff is {$material['diff.patch']}, the commits with their messages {$material['commits.txt']}, and the changed files {$material['changed-files.txt']}.",
            $spec,
            'Spawn the shipkit-standards-reviewer and shipkit-spec-reviewer agents with the Agent tool, in the foreground, as the skill says, each on the model its definition in .ai/agents pins, whatever a general table gives for code review. Give each the paths of the material files to read instead of commands to run, and report what they find; never review the diff yourself in their place.',
            'Report what the skill says the review is for.',
            ...ReviewContract::sharedRules('the full report'),
        ]);

        $result = Process::timeout($timeout)->run(implode(' ', [
            'claude -p '.escapeshellarg($prompt),
            '--output-format json',
            '--json-schema '.escapeshellarg(ReviewContract::schemaJson()),
            '--permission-mode dontAsk',
            '--allowedTools '.escapeshellarg(self::ALLOWED_TOOLS),
            '--model '.escapeshellarg((string) config('shipkit.review.model', 'sonnet')),
            '--effort '.escapeshellarg((string) config('shipkit.review.effort', 'low')),
            '--no-session-persistence',
        ]));

        $output = json_decode($result->output(), true);
        $decoded = is_array($output) ? ($output['structured_output'] ?? json_decode((string) ($output['result'] ?? ''), true)) : null;
        $review = $result->failed() ? null : ReviewContract::parse($decoded);

        if ($review === null) {
            $reason = is_array($output) && is_string($output['result'] ?? null) ? $output['result'] : trim($result->errorOutput());

            throw new RuntimeException('The reviewer gave no result. '.($reason === '' ? 'Run it again.' : $reason));
        }

        return $review;
    }
}
