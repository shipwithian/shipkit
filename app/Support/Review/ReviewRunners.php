<?php

namespace App\Support\Review;

use RuntimeException;

/**
 * Resolves the review runner configured in `shipkit.review.runner`.
 */
class ReviewRunners
{
    /**
     * Every supported runner, by the name `shipkit.review.runner` gives it.
     *
     * @var array<string, class-string<ReviewRunner>>
     */
    public const array RUNNERS = [
        'claude' => ClaudeReviewRunner::class,
        'codex' => CodexReviewRunner::class,
    ];

    /**
     * @throws RuntimeException when the configured runner is unsupported
     */
    public function configured(): ReviewRunner
    {
        $runner = strtolower(trim((string) config('shipkit.review.runner', 'claude')));

        if (isset(self::RUNNERS[$runner])) {
            return new (self::RUNNERS[$runner]);
        }

        return match ($runner) {
            'antigravity' => throw new RuntimeException('shipkit.review.runner is set to `antigravity`, which is not supported yet (Antigravity headless print mode requires interactive sign-in, has a known subprocess hang, and has no JSON schema flag). Use `claude` or `codex` for automated reviews instead.'),
            default => throw new RuntimeException("Unsupported shipkit.review.runner `{$runner}`. Supported runners are: ".implode(', ', array_keys(self::RUNNERS)).'.'),
        };
    }
}
