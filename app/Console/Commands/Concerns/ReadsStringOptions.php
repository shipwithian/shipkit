<?php

namespace App\Console\Commands\Concerns;

trait ReadsStringOptions
{
    /**
     * A non-empty string argument or option, or null when it is missing or empty.
     */
    private function stringOption(string $name): ?string
    {
        $value = $this->hasArgument($name) ? $this->argument($name) : $this->option($name);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
