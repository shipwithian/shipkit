<?php

namespace App\Support\Review;

use App\Console\Commands\ReviewCommand;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Checks whether a commit was reviewed: it carries ShipKit's `shipkit/review` commit status, or it
 * is the merge of a pull request whose last commit a review comment names. A cloud session may
 * comment but not set the status.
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

        return (int) trim($result->output()) > 0 || $this->reviewedOnPullRequest($repository, $sha);
    }

    private function reviewedOnPullRequest(string $repository, string $sha): bool
    {
        $merged = $this->lines(
            "repos/{$repository}/commits/{$sha}/pulls",
            '.[] | select(.merged_at != null and .merge_commit_sha == "'.$sha.'") | "\(.number) \(.head.sha)"',
            "the pull request of {$sha}",
        );

        foreach ($merged as $pullRequest) {
            [$number, $head] = explode(' ', $pullRequest, 2);

            // Anyone may comment on a public repository, so only its own people and CI count.
            $comments = $this->lines(
                "repos/{$repository}/issues/{$number}/comments?per_page=100",
                '.[] | select((.author_association | IN("OWNER", "MEMBER", "COLLABORATOR")) or .user.login == "github-actions[bot]") | select(.body | contains("'.ReviewCommand::headMarker($head).'")) | .id',
                "the review of pull request #{$number}",
            );

            if ($comments !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function lines(string $path, string $jq, string $reading): array
    {
        $result = Process::run('gh api --paginate '.escapeshellarg($path).' --jq '.escapeshellarg($jq));

        if ($result->failed()) {
            throw new RuntimeException("Could not read {$reading}: ".trim($result->errorOutput()));
        }

        return array_values(array_filter(explode("\n", trim($result->output()))));
    }
}
