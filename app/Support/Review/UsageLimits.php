<?php

namespace App\Support\Review;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Remembers that a runner hit its usage limit, until the time its message gives or else for an hour,
 * so the next reviews start with one that can answer. Each marker is a file in the git directory every worktree of a clone shares.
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
            File::put($this->path($gitDirectory, $runner), (string) $this->resetsAt($failure)->getTimestamp());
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

        return is_file($path) && (int) File::get($path) > now()->getTimestamp();
    }

    /**
     * When the message says the limit ends, such as "try again at Jan 9th, 2027 7:47 PM", but at most
     * a month from now, so a misread date cannot retire a runner.
     */
    private function resetsAt(string $failure): CarbonImmutable
    {
        $now = CarbonImmutable::now();
        $fallback = $now->addMinutes(self::REMEMBERED_MINUTES);

        if (preg_match('/try again at ([A-Z][a-z]{2,8} \d{1,2}(?:st|nd|rd|th)?, \d{4} \d{1,2}:\d{2} [AP]M)/', $failure, $match) !== 1) {
            return $fallback;
        }

        try {
            $resetsAt = CarbonImmutable::parse((string) preg_replace('/(?<=\d)(?:st|nd|rd|th)/', '', $match[1]), date_default_timezone_get());
        } catch (Throwable) {
            return $fallback;
        }

        return $resetsAt->isAfter($now) ? $resetsAt->min($now->addMonth()) : $fallback;
    }

    private function path(string $gitDirectory, ReviewRunner $runner): string
    {
        return "{$gitDirectory}/".self::FILE.$runner->name();
    }
}
