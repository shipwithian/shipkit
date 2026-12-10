<?php

namespace App\Support\Review;

/**
 * Paths to the review material written to disk, plus unreadable-spec metadata when the spec issue
 * could not be fetched.
 */
final readonly class ReviewMaterial
{
    /**
     * @param  array<string, string>  $paths
     */
    public function __construct(
        public array $paths,
        public ?string $unreadableIssue = null,
        public ?string $unreadableReason = null,
    ) {}
}
