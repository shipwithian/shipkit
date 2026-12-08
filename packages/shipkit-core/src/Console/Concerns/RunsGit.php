<?php

namespace ShipKit\Core\Console\Concerns;

use Illuminate\Support\Facades\Process;
use RuntimeException;

trait RunsGit
{
    /**
     * The output of a git command, which must succeed.
     *
     * @throws RuntimeException when git fails
     */
    private function git(string $arguments, string $doing): string
    {
        $result = Process::run("git {$arguments}");

        if ($result->failed()) {
            throw new RuntimeException("git failed while {$doing}: ".trim($result->errorOutput()));
        }

        return $result->output();
    }

    /**
     * The output of a git command, or null when it fails. For warnings and other advice, where a
     * failure only skips the advice.
     */
    private function gitOrNull(string $arguments): ?string
    {
        $result = Process::run("git {$arguments}");

        return $result->failed() ? null : $result->output();
    }

    /**
     * The earliest Unix timestamp a `git log --format=%at ...` command prints, or null when it
     * prints none or fails. Used for warnings, so a failure only skips the warning.
     */
    private function oldestTimestamp(string $logArguments): ?int
    {
        $result = Process::run("git {$logArguments}");
        $timestamps = array_filter(array_map(intval(...), preg_split('/\R/', trim($result->output())) ?: []));

        return $result->failed() || $timestamps === [] ? null : min($timestamps);
    }
}
