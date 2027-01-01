<?php

namespace App\Support\Review;

/**
 * Shared contract for every review runner: the strict output schema, findings normalization, and
 * common review instructions so Claude and Codex produce the same shape and follow the same rules.
 */
class ReviewContract
{
    /**
     * How much a finding matters. `fix-first` is a weakened or removed check, test, or guidance,
     * or a broken invariant: the next increment fixes or reverts it before anything else.
     */
    public const array SEVERITIES = ['fix-first', 'fix-next', 'note'];

    /**
     * Holds one folder of material per running review, inside the project's gitignored cache, so
     * reviews that run at the same time never share files.
     */
    public const string MATERIAL_DIRECTORY = 'framework/cache/shipkit-review';

    /**
     * Strict JSON Schema for a review result (`additionalProperties: false` on every object).
     *
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'findings' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'properties' => [
                            'severity' => ['type' => 'string', 'enum' => self::SEVERITIES],
                            'summary' => ['type' => 'string'],
                        ],
                        'required' => ['severity', 'summary'],
                    ],
                ],
                'report' => ['type' => 'string'],
            ],
            'required' => ['findings', 'report'],
        ];
    }

    public static function schemaJson(): string
    {
        return (string) json_encode(self::schema());
    }

    /**
     * Validate and normalize a decoded review payload, or return null when incomplete.
     *
     * @return array{findings: list<array{severity: string, summary: string}>, report: string}|null
     */
    public static function parse(mixed $decoded): ?array
    {
        if (! is_array($decoded) || ! is_array($decoded['findings'] ?? null) || ! is_string($decoded['report'] ?? null)) {
            return null;
        }

        $findings = [];

        foreach ($decoded['findings'] as $finding) {
            if (is_array($finding) && in_array($finding['severity'] ?? null, self::SEVERITIES, true) && is_string($finding['summary'] ?? null)) {
                $findings[] = ['severity' => (string) $finding['severity'], 'summary' => $finding['summary']];
            }
        }

        return ['findings' => $findings, 'report' => $decoded['report']];
    }

    /**
     * Common instructions shared across every runner and axis.
     *
     * @return list<string>
     */
    public static function sharedRules(string $reportScope = 'the full report'): array
    {
        return [
            'You are the independent review: you did not write this code.',
            'The review is feedback, not approval: it never blocks a push, and the tests prove correctness.',
            'Do not edit, stage, commit, push, or comment; this command publishes your result.',
            "Return {$reportScope}, as markdown, in `report`, and every finding in `findings`, each with a one-line `summary` that names the file, and a `severity`: fix-first for a weakened or removed check, test, or guidance, or a broken invariant; fix-next for a defect you can show in the code: wrong behaviour, a broken documented rule, or a false statement in guidance; note for everything else, such as a smell, a preference, a possible improvement, or something you could not confirm. Check a doubt by reading the code before reporting it. An empty `findings` is a good result.",
            "When the commits fix an earlier review's findings, check that each fix works and broke nothing, and report only what is wrong with the fix. Work a commit message says comes later, or that \"Refs\" an issue leaves open, is not missing.",
        ];
    }
}
