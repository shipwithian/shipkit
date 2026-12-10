<?php

namespace App\Support\Review;

/**
 * Outcome of inspecting whether a trunk commit carries a `shipkit/review` commit status once past
 * the grace window.
 */
final readonly class TrunkReviewAuditResult
{
    public function __construct(
        public string $sha,
        public int $ageMinutes,
        public bool $withinGrace,
        public bool $reviewed,
    ) {}

    public function shortSha(): string
    {
        return substr($this->sha, 0, 7);
    }
}
