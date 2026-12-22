<?php

namespace App\Console\Commands\Concerns;

use Dotenv\Dotenv;

trait IsolatesChildProcesses
{
    /**
     * Unset, for a child process, every variable the application loaded from its environment file
     * (`.env`, or the `.env.{environment}` Laravel chose instead). A child process inherits them,
     * and `phpunit.xml` does not override a variable that is already set, so without this
     * `composer ci:check` would run the tests as `APP_ENV=local` and fail where the same command
     * passes in a terminal. A variable the shell set to a different value stays: Laravel never
     * overwrites one, so a live value that differs from the file's came from the shell. One the
     * shell set to the file's own value cannot be told apart, and is unset.
     *
     * @return array<string, false>
     */
    private function withoutLoadedEnvironment(): array
    {
        $file = app()->environmentFilePath();

        if (! is_file($file)) {
            return [];
        }

        $loaded = array_filter(
            Dotenv::parse((string) file_get_contents($file)),
            fn (?string $value, string $key): bool => in_array(getenv($key), [false, $value], true),
            ARRAY_FILTER_USE_BOTH,
        );

        return array_fill_keys(array_keys($loaded), false);
    }
}
