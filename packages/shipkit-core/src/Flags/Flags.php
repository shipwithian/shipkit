<?php

namespace ShipKit\Core\Flags;

use Laravel\Pennant\Feature;

/**
 * The application's flags: the classes in `app/Flags`, each extending Flag. Bound in the
 * container, so a test can point it at fixture flags.
 */
class Flags
{
    /**
     * The folder flags live in, relative to the application's base path.
     */
    public const string DIRECTORY = 'app/Flags';

    /**
     * @param  string  $directory  the absolute path of the flags folder
     * @param  string  $namespace  the namespace of the classes in it
     */
    public function __construct(private readonly string $directory, private readonly string $namespace) {}

    /**
     * The application's own flags folder.
     */
    public static function forApplication(): self
    {
        return new self(base_path(self::DIRECTORY), app()->getNamespace().'Flags');
    }

    /**
     * Every flag class, by its file in `app/Flags`.
     *
     * @return list<class-string<Flag>>
     */
    public function classes(): array
    {
        return array_keys($this->files());
    }

    /**
     * The file of each flag class, keyed by class.
     *
     * @return array<class-string<Flag>, string>
     */
    public function files(): array
    {
        $files = glob($this->directory.'/*.php') ?: [];
        sort($files);

        /** @var array<class-string<Flag>, string> */
        return array_combine(array_map(fn (string $file): string => $this->namespace.'\\'.basename($file, '.php'), $files), $files);
    }

    /**
     * Register every flag with Pennant, so `Feature::all()` and `pennant:purge --except-registered` know them.
     */
    public function discover(): void
    {
        if (is_dir($this->directory)) {
            Feature::discover($this->namespace, $this->directory);
        }
    }

    /**
     * Whether each flag is on for a user, or for a guest, keyed by the flag's name.
     *
     * @return array<string, bool>
     */
    public function activeFor(mixed $user): array
    {
        $classes = $this->classes();

        if ($classes === []) {
            return [];
        }

        return array_map(fn (mixed $value): bool => $value !== false, Feature::for($user)->values($classes));
    }

    /**
     * The flag with this name or class basename, or null when there is none.
     *
     * @return class-string<Flag>|null
     */
    public function find(string $name): ?string
    {
        foreach ($this->classes() as $class) {
            if ($name === class_basename($class) || $name === Feature::name($class)) {
                return $class;
            }
        }

        return null;
    }

    /**
     * Turn every flag on, so a test run covers the switched-on path of all unfinished work.
     */
    public function switchAllOn(): void
    {
        foreach ($this->classes() as $class) {
            Feature::define(Feature::name($class), true);
        }
    }
}
