<?php

namespace App\Support\Review;

use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Inspects a trunk commit's age and whether it carries ShipKit's `shipkit/review` commit status
 * on GitHub once past the grace window. Shared by `shipkit:review-audit` and `shipkit:doctor`.
 */
class TrunkReviewAudit
{
    public function __construct(private ReviewStatus $reviewStatus) {}

    /**
     * @throws RuntimeException when the ref cannot be resolved or GitHub cannot be queried
     */
    public function inspect(string $repository, string $ref, int $graceMinutes): TrunkReviewAuditResult
    {
        $shaResult = Process::run('git rev-parse --verify '.escapeshellarg("{$ref}^{commit}"));

        if ($shaResult->failed() || trim($shaResult->output()) === '') {
            throw new RuntimeException("git failed while finding {$ref}: ".trim($shaResult->errorOutput()));
        }

        $sha = trim($shaResult->output());
        $short = substr($sha, 0, 7);
        $timestampResult = Process::run('git show -s --format=%ct '.escapeshellarg($sha));

        if ($timestampResult->failed() || ! ctype_digit(trim($timestampResult->output()))) {
            throw new RuntimeException("git failed while reading the timestamp of {$short}: ".trim($timestampResult->errorOutput()));
        }

        $committedAt = (int) trim($timestampResult->output());
        $ageMinutes = max(0, intdiv(now()->getTimestamp() - $committedAt, 60));

        if ($graceMinutes > 0 && $ageMinutes < $graceMinutes) {
            return new TrunkReviewAuditResult($sha, $ageMinutes, withinGrace: true, reviewed: false);
        }

        return new TrunkReviewAuditResult(
            $sha,
            $ageMinutes,
            withinGrace: false,
            reviewed: $this->reviewStatus->exists($repository, $sha),
        );
    }

    public function inspectOrNull(string $repository, string $ref, int $graceMinutes): ?TrunkReviewAuditResult
    {
        try {
            return $this->inspect($repository, $ref, $graceMinutes);
        } catch (RuntimeException) {
            return null;
        }
    }
}
