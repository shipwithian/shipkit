<?php

namespace App\Support\Review;

use App\Console\Commands\ReviewCommand;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Checks whether a commit already carries ShipKit's `shipkit/review` commit status on GitHub.
 */
class ReviewStatus
{
    public function exists(string $repository, string $sha): bool
    {
        $jq = '[.[] | select(.context == "'.ReviewCommand::STATUS_CONTEXT.'")] | length';
        $result = Process::run("gh api repos/{$repository}/commits/{$sha}/statuses --jq ".escapeshellarg($jq));

        if ($result->failed()) {
            throw new RuntimeException('Could not check '.ReviewCommand::STATUS_CONTEXT." status on {$sha}: ".trim($result->errorOutput()));
        }

        return (int) trim($result->output()) > 0;
    }
}
