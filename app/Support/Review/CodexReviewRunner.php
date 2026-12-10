<?php

namespace App\Support\Review;

use App\Console\Commands\ReviewCommand;
use App\Support\Agents\AgentDefinitions;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Runs ShipKit's two review axes (Standards and Spec) as two read-only `codex exec` calls with
 * JSON-schema-constrained output, instead of relying on sub-agents.
 */
class CodexReviewRunner implements ReviewRunner
{
    public function name(): string
    {
        return 'codex';
    }

    public function binary(): string
    {
        return 'codex';
    }

    public function label(): string
    {
        return 'Codex';
    }

    public function installSite(): string
    {
        return 'https://developers.openai.com/codex';
    }

    /**
     * @param  array<string, string>  $material
     * @return array{findings: list<array{severity: string, summary: string}>, report: string}
     */
    public function review(string $base, string $end, ?string $issue, array $material, int $timeout): array
    {
        $directory = storage_path(ReviewCommand::MATERIAL_DIRECTORY);
        $schemaPath = "{$directory}/output-schema.json";
        file_put_contents($schemaPath, $this->schema());

        $axes = [
            'standards' => [
                'prompt' => $this->standardsPrompt($base, $end, $material),
                'output' => "{$directory}/standards-output.json",
            ],
        ];

        if ($issue !== null) {
            $axes['spec'] = [
                'prompt' => $this->specPrompt($base, $end, $issue, $material),
                'output' => "{$directory}/spec-output.json",
            ];
        }

        $model = config('shipkit.review.codex.model');
        $effort = config('shipkit.review.codex.effort');
        $modelOption = is_string($model) && $model !== '' ? $model : null;
        $effortOption = is_string($effort) && $effort !== '' ? $effort : null;

        $results = Process::pool(function (Pool $pool) use ($axes, $schemaPath, $modelOption, $effortOption, $timeout): void {
            foreach ($axes as $axis => $definition) {
                $pool->as($axis)
                    ->timeout($timeout)
                    ->input($definition['prompt'])
                    ->command($this->command($schemaPath, $definition['output'], $modelOption, $effortOption));
            }
        })->wait()->collect();

        $standards = $this->parseAxisResult('Standards', $results->get('standards'), $axes['standards']['output']);
        $spec = $issue === null
            ? ['findings' => [], 'report' => 'No spec issue was referenced in these commits; Spec axis skipped.']
            : $this->parseAxisResult('Spec', $results->get('spec'), $axes['spec']['output']);

        $report = implode("\n\n", [
            '## Standards',
            trim($standards['report']),
            '## Spec',
            trim($spec['report']),
        ]);

        return [
            'findings' => [...$standards['findings'], ...$spec['findings']],
            'report' => $report,
        ];
    }

    private function command(string $schemaPath, string $outputPath, ?string $model, ?string $effort): string
    {
        $parts = [
            'codex exec',
            '--sandbox read-only',
            '--ephemeral',
            '--output-schema '.escapeshellarg($schemaPath),
            '-o '.escapeshellarg($outputPath),
        ];

        if ($model !== null) {
            $parts[] = '--model '.escapeshellarg($model);
        }

        if ($effort !== null) {
            $parts[] = '-c '.escapeshellarg("model_reasoning_effort=\"{$effort}\"");
        }

        $parts[] = '-';

        return implode(' ', $parts);
    }

    private function schema(): string
    {
        return (string) json_encode([
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'findings' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'properties' => [
                            'severity' => ['type' => 'string', 'enum' => ReviewCommand::SEVERITIES],
                            'summary' => ['type' => 'string'],
                        ],
                        'required' => ['severity', 'summary'],
                    ],
                ],
                'report' => ['type' => 'string'],
            ],
            'required' => ['findings', 'report'],
        ]);
    }

    /**
     * @param  array<string, string>  $material
     */
    private function standardsPrompt(string $base, string $end, array $material): string
    {
        return implode("\n\n", array_filter([
            $this->agentBrief('shipkit-standards-reviewer.md'),
            implode(' ', [
                "Review the commits {$base}..{$end} on the Standards axis.",
                "The material is already gathered, so read these files instead of running git or gh commands: diff in {$material['diff.patch']}, commits in {$material['commits.txt']}, changed files in {$material['changed-files.txt']}.",
                'Consult .ai/guidelines/shipkit/architecture.md, .ai/skills/review-diff/CHECKLIST.md, the smell baseline in .ai/skills/review-diff/SKILL.md, .ai/rules/index.md (and every rule file matching the changed files), and .ai/rules/enforcement.md (skipping anything composer ci:check already enforces).',
                'You are the independent review: you did not write this code. The review is feedback, not approval: it never blocks a push, and the tests prove correctness.',
                'Do not edit, stage, commit, push, or comment; this command publishes your result.',
                'Return your Standards axis report as markdown in `report`, and every finding in `findings`, each with a one-line `summary` that names the file, and a `severity`: fix-first for a weakened or removed check, test, or guidance, or a broken invariant; fix-next for anything else to change; note for a remark that needs no change. An empty `findings` means nothing to change.',
            ]),
        ]));
    }

    /**
     * @param  array<string, string>  $material
     */
    private function specPrompt(string $base, string $end, string $issue, array $material): string
    {
        return implode("\n\n", array_filter([
            $this->agentBrief('shipkit-spec-reviewer.md'),
            implode(' ', [
                "Review the commits {$base}..{$end} on the Spec axis against GitHub issue #{$issue}.",
                "The material is already gathered, so read these files instead of running git or gh commands: diff in {$material['diff.patch']}, commits in {$material['commits.txt']}, changed files in {$material['changed-files.txt']}, and the spec in {$material['spec.md']}.",
                'You are the independent review: you did not write this code. The review is feedback, not approval: it never blocks a push, and the tests prove correctness.',
                'Do not edit, stage, commit, push, or comment; this command publishes your result.',
                'Return your Spec axis report as markdown in `report`, and every finding in `findings`, each with a one-line `summary` that names the file, and a `severity`: fix-first for a weakened or removed check, test, or guidance, or a broken invariant; fix-next for anything else to change; note for a remark that needs no change. An empty `findings` means nothing to change.',
            ]),
        ]));
    }

    /**
     * Read an agent brief from `.ai/agents/`, stripping YAML frontmatter.
     */
    private function agentBrief(string $file): string
    {
        $path = AgentDefinitions::SOURCE_DIRECTORY."/{$file}";

        if (! is_file($path)) {
            return '';
        }

        $contents = (string) file_get_contents($path);

        return trim((string) preg_replace('/\A---\R.*?\R---\R?/s', '', $contents, 1));
    }

    /**
     * @return array{findings: list<array{severity: string, summary: string}>, report: string}
     */
    private function parseAxisResult(string $axis, mixed $result, string $outputPath): array
    {
        if (! $result instanceof ProcessResult) {
            throw new RuntimeException("The {$axis} reviewer gave no result. Run it again.");
        }

        $raw = is_file($outputPath) ? trim((string) file_get_contents($outputPath)) : '';

        if ($raw === '') {
            $raw = trim($result->output());
        }

        $review = json_decode($raw, true);

        if ($result->failed() || ! is_array($review) || ! is_array($review['findings'] ?? null) || ! is_string($review['report'] ?? null)) {
            $reason = trim($result->errorOutput());

            throw new RuntimeException("The {$axis} reviewer gave no result. ".($reason === '' ? 'Run it again.' : $reason));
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
