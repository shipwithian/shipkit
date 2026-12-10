<?php

namespace App\Support\Review;

use RuntimeException;

/**
 * A headless AI CLI that runs ShipKit's independent two-axis review against gathered diff material.
 */
interface ReviewRunner
{
    public function name(): string;

    public function binary(): string;

    public function label(): string;

    public function installSite(): string;

    /**
     * The repository secret name that funds this runner in GitHub Actions (when `shipkit.ship.review` is `ci`).
     */
    public function apiKeySecret(): string;

    /**
     * Run the review on the gathered material and return the normalized findings and markdown report.
     *
     * @param  array<string, string>  $material
     * @return array{findings: list<array{severity: string, summary: string}>, report: string}
     *
     * @throws RuntimeException when the runner fails or returns no structured review
     */
    public function review(string $base, string $end, ?string $issue, array $material, int $timeout): array;
}
