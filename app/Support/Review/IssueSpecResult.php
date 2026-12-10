<?php

namespace App\Support\Review;

/**
 * Result of fetching and rendering a spec issue for a review session.
 */
final readonly class IssueSpecResult
{
    public function __construct(
        public string $contents,
        public bool $readable,
        public ?string $reason = null,
    ) {}
}
