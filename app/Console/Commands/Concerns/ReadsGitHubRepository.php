<?php

namespace App\Console\Commands\Concerns;

use Illuminate\Support\Facades\Process;

trait ReadsGitHubRepository
{
    /**
     * The `owner/name` of the origin remote when it is on GitHub.
     */
    private function gitHubRepository(): ?string
    {
        $remote = Process::run('git remote get-url origin');

        if ($remote->failed() || ! preg_match('#github\.com[:/]([\w.-]+/[\w.-]+?)(?:\.git)?/?$#', trim($remote->output()), $match)) {
            return null;
        }

        return $match[1];
    }

    /**
     * Whether gh can use the repository. A cloud session's token works for REST calls although
     * `gh auth status` calls it invalid, so a failed status is confirmed with a REST call.
     */
    private function gitHubSignedIn(string $repository): bool
    {
        return Process::run('gh auth status')->successful()
            || Process::run("gh api repos/{$repository} --jq .default_branch")->successful();
    }
}
