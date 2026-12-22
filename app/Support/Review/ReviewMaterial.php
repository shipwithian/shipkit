<?php

namespace App\Support\Review;

/**
 * Paths to the review material written to disk, plus unreadable-spec metadata when the spec issue
 * could not be fetched.
 */
final readonly class ReviewMaterial
{
    /**
     * @param  string  $directory  the absolute path of this review's own folder
     * @param  array<string, string>  $paths
     */
    public function __construct(
        public string $directory,
        public array $paths,
        public ?string $unreadableIssue = null,
        public ?string $unreadableReason = null,
    ) {}
}
