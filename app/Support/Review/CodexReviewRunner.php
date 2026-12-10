<?php

namespace App\Support\Review;

use App\Support\Agents\AgentDefinitions;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Runs ShipKit's two review axes (Standards and Spec) in parallel as two isolated, read-only
 * `codex exec` calls with JSON-schema-constrained output, instead of relying on sub-agents.
 */
class CodexReviewRunner implements ReviewRunner
{
    /**
     * @param  string  $agentsDirectory  where the reviewers' briefs live, ShipKit's `.ai/agents`
     */
    public function __construct(private readonly string $agentsDirectory = AgentDefinitions::SOURCE_DIRECTORY) {}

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

    public function apiKeySecret(): string
    {
        return 'OPENAI_API_KEY';
    }

    /**
     * @param  array<string, string>  $material
     * @return array{findings: list<array{severity: string, summary: string}>, report: string}
     */
    public function review(string $base, string $end, ?string $issue, array $material, int $timeout): array
    {
        $standardsBrief = $this->agentBrief('shipkit-standards-reviewer.md');
        $specBrief = $this->agentBrief('shipkit-spec-reviewer.md');

        $directory = storage_path(ReviewContract::MATERIAL_DIRECTORY);
        $schemaPath = "{$directory}/output-schema.json";
        file_put_contents($schemaPath, ReviewContract::schemaJson());

        $axes = [
            'standards' => [
                'prompt' => $this->standardsPrompt($standardsBrief, $base, $end, $material),
                'output' => "{$directory}/standards-output.json",
            ],
            'spec' => [
                'prompt' => $this->specPrompt($specBrief, $base, $end, $issue, $material),
                'output' => "{$directory}/spec-output.json",
            ],
        ];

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
        $spec = $this->parseAxisResult('Spec', $results->get('spec'), $axes['spec']['output']);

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
            '--ignore-user-config',
            '--ignore-rules',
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

    /**
     * @param  array<string, string>  $material
     */
    private function standardsPrompt(string $brief, string $base, string $end, array $material): string
    {
        return implode("\n\n", [
            $brief,
            implode(' ', [
                "Review the commits {$base}..{$end} on the Standards axis.",
                "The material is already gathered, so read these files instead of running git or gh commands: diff in {$material['diff.patch']}, commits in {$material['commits.txt']}, changed files in {$material['changed-files.txt']}.",
                'Consult .ai/guidelines/shipkit/architecture.md, .ai/skills/review-diff/CHECKLIST.md, the smell baseline in .ai/skills/review-diff/SKILL.md, .ai/rules/index.md (and every rule file matching the changed files), and .ai/rules/enforcement.md (skipping anything composer ci:check already enforces).',
                ...ReviewContract::sharedRules('your Standards axis report'),
            ]),
        ]);
    }

    /**
     * @param  array<string, string>  $material
     */
    private function specPrompt(string $brief, string $base, string $end, ?string $issue, array $material): string
    {
        $target = $issue === null
            ? "There is no GitHub spec issue; review the commits {$base}..{$end} on the Spec axis against the commit messages in {$material['commits.txt']} to check whether the diff faithfully implements what the commits claim, with no missing pieces or unintended scope creep."
            : "Review the commits {$base}..{$end} on the Spec axis against GitHub issue #{$issue}, saved in {$material['spec.md']}.";

        return implode("\n\n", [
            $brief,
            implode(' ', [
                $target,
                "The material is already gathered, so read these files instead of running git or gh commands: diff in {$material['diff.patch']}, commits in {$material['commits.txt']}, changed files in {$material['changed-files.txt']}".($issue === null ? '.' : ", and the spec in {$material['spec.md']}."),
                ...ReviewContract::sharedRules('your Spec axis report'),
            ]),
        ]);
    }

    /**
     * Read an agent brief from `.ai/agents/`, stripping YAML frontmatter. A reviewer without its
     * brief would review without its checklist, so a missing or empty brief stops the review.
     *
     * @throws RuntimeException when the brief is missing or empty
     */
    private function agentBrief(string $file): string
    {
        $path = "{$this->agentsDirectory}/{$file}";
        $contents = is_file($path) ? (string) file_get_contents($path) : '';
        $brief = trim((string) preg_replace('/\A---\R.*?\R---\R?/s', '', $contents, 1));

        if ($brief === '') {
            throw new RuntimeException("The Codex reviewers need their brief, but .ai/agents/{$file} is missing or empty. Restore it from ShipKit, then run the review again.");
        }

        return $brief;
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

        $review = $result->failed() ? null : ReviewContract::parse(json_decode($raw, true));

        if ($review === null) {
            throw new RuntimeException("The {$axis} reviewer gave no result. ".$this->extractError($result->errorOutput()));
        }

        return $review;
    }

    /**
     * Pull Codex's actual `ERROR:` line out of stderr, skipping its startup banner and background
     * tracing noise. When the error payload is JSON, return its human-readable message.
     */
    private function extractError(string $errorOutput): string
    {
        if (preg_match_all('/^ERROR:\s*(.+)$/m', $errorOutput, $matches) > 0) {
            $raw = trim((string) end($matches[1]));
            $decoded = json_decode($raw, true);

            if (is_array($decoded)) {
                $message = $decoded['error']['message'] ?? $decoded['message'] ?? $decoded['detail'] ?? null;

                if (is_string($message) && $message !== '') {
                    return $message;
                }
            }

            if ($raw !== '') {
                return $raw;
            }
        }

        $lines = array_values(array_filter(array_map(trim(...), explode("\n", $errorOutput)), fn (string $line): bool => $line !== ''));

        return $lines === [] ? 'Run it again.' : end($lines);
    }
}
