<?php

namespace App\Support\Review;

use Illuminate\Support\Facades\File;

/**
 * Remembers for an hour that a runner hit its usage limit, so the next reviews start with one that
 * can answer. Each marker is a file in the git directory every worktree of a clone shares.
 */
class UsageLimits
{
    public const string FILE = 'shipkit-review-limit-';

    private const int REMEMBERED_MINUTES = 60;

    private const string LIMIT = '/usage limit|hit your (?:[\w-]+ )?limit|quota exceeded/i';

    /**
     * Keep the failure in mind when it was a usage limit.
     */
    public function record(string $gitDirectory, ReviewRunner $runner, string $failure): void
    {
        if (preg_match(self::LIMIT, $failure) === 1 && is_dir($gitDirectory)) {
            File::put($this->path($gitDirectory, $runner), '');
        }
    }

    /**
     * The runners in their order, with those that recently hit a limit last: still tried when
     * nothing else works.
     *
     * @param  non-empty-list<ReviewRunner>  $runners
     * @return non-empty-list<ReviewRunner>
     */
    public function limitedLast(string $gitDirectory, array $runners): array
    {
        usort($runners, fn (ReviewRunner $first, ReviewRunner $second): int => $this->isLimited($gitDirectory, $first) <=> $this->isLimited($gitDirectory, $second));

        return $runners;
    }

    private function isLimited(string $gitDirectory, ReviewRunner $runner): bool
    {
        $path = $this->path($gitDirectory, $runner);

        return is_file($path) && File::lastModified($path) > now()->subMinutes(self::REMEMBERED_MINUTES)->getTimestamp();
    }

    private function path(string $gitDirectory, ReviewRunner $runner): string
    {
        return "{$gitDirectory}/".self::FILE.$runner->name();
    }
}
