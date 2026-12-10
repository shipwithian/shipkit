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
     * Known runners that are not supported yet, with the reason shown when configured.
     *
     * @var array<string, string>
     */
    public const array UNSUPPORTED = [
        'antigravity' => 'Antigravity headless print mode requires interactive sign-in, has a known subprocess hang, and has no JSON schema flag',
    ];

    /**
     * @throws RuntimeException when the configured runner is unsupported
     */
    public function configured(): ReviewRunner
    {
        $runner = strtolower(trim((string) config('shipkit.review.runner', 'claude')));

        if (isset(self::RUNNERS[$runner])) {
            return app()->make(self::RUNNERS[$runner]);
        }

        $supported = implode(', ', array_keys(self::RUNNERS));

        if (isset(self::UNSUPPORTED[$runner])) {
            throw new RuntimeException("shipkit.review.runner is set to `{$runner}`, which is not supported yet (".self::UNSUPPORTED[$runner]."). Use {$supported} for automated reviews instead.");
        }

        throw new RuntimeException("Unsupported shipkit.review.runner `{$runner}`. Supported runners are: {$supported}.");
    }
}
