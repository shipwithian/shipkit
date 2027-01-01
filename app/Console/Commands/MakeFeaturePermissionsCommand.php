<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ReadsStringOptions;
use App\Support\Architecture\ProjectLayout;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

/**
 * A permission that only a seeder creates never reaches production, which runs migrations and no
 * seeders. This writes the four files that get it there, the same for every feature.
 */
#[Signature('make:feature-permissions
    {feature : A feature that exists, such as Announcements}
    {names* : Each permission as it is stored, such as "manage announcements resource"}')]
#[Description('Write a feature\'s permission enum, its seeder, the migration that runs the seeder on deploy, and that migration\'s test')]
class MakeFeaturePermissionsCommand extends Command
{
    use ReadsStringOptions;

    public function handle(Filesystem $files): int
    {
        $feature = $this->stringOption('feature') ?? '';

        if (! $this->isFeature($files, $feature)) {
            $this->components->error("There is no {$feature} feature. Create it first with `php artisan make:feature ".Str::studly($feature).'`.');

            return self::FAILURE;
        }

        $cases = [];

        foreach ((array) $this->argument('names') as $name) {
            if (! preg_match('/^[a-z][a-z0-9]*(?:[ -][a-z0-9]+)*$/', $name)) {
                $this->components->error('Permission names are lowercase words, such as "manage '.Str::lower(Str::headline($feature))." resource\"; got \"{$name}\".");

                return self::FAILURE;
            }

            $cases[Str::studly($name)] = $name;
        }

        $subject = Str::singular($feature);
        $enum = "{$subject}Permission";
        $seeder = "{$enum}Seeder";
        $migration = 'seed_'.Str::snake($subject).'_permissions';
        $targets = [
            "app/Enums/{$enum}.php" => 'feature-permission-enum',
            "database/seeders/{$seeder}.php" => 'feature-permission-seeder',
            'database/migrations/'.now()->format('Y_m_d_His')."_{$migration}.php" => 'feature-permission-migration',
            "tests/Feature/{$feature}/Seed{$subject}PermissionsMigrationTest.php" => 'feature-permission-migration-test',
        ];

        $taken = [
            ...array_filter(array_keys($targets), fn (string $path): bool => $files->exists(base_path($path))),
            ...$files->glob(base_path("database/migrations/*_{$migration}.php")),
        ];

        if ($taken !== []) {
            $this->components->error("{$enum} is already generated. Add the new case to app/Enums/{$enum}.php, then add a migration of its own that runs {$seeder}, as the first one does: production never runs a migration twice.");

            return self::FAILURE;
        }

        $quoted = array_map(fn (string $name): string => "'{$name}'", array_values($cases));
        $replacements = [
            '{{ feature }}' => Str::lower(Str::headline($feature)),
            '{{ enum }}' => $enum,
            '{{ seeder }}' => $seeder,
            '{{ migration }}' => $migration,
            '{{ function }}' => "seed{$subject}PermissionsMigration",
            '{{ cases }}' => implode("\n", array_map(fn (string $case, string $name): string => "    case {$case} = '{$name}';", array_keys($cases), $cases)),
            '{{ names }}' => implode(', ', $quoted),
            '{{ name }}' => $quoted[0],
        ];

        foreach ($targets as $path => $stub) {
            $files->ensureDirectoryExists(dirname(base_path($path)));
            $files->put(base_path($path), $this->sortImports(strtr($files->get(__DIR__."/../../../stubs/{$stub}.stub"), $replacements)));
        }

        $files->delete(base_path("tests/Feature/{$feature}/.gitkeep"));

        $this->components->info("Created {$enum} and what gets its permissions into production:");
        $this->components->bulletList(array_keys($targets));
        $this->registerSeeder($files, $seeder);
        $this->components->bulletList([
            "Check them in the feature's policy, such as \$user->can({$enum}::".array_key_first($cases).'->value).',
            'The super admin holds them only once seeded: a test that needs that seeds DatabaseSeeder.',
        ]);

        return self::SUCCESS;
    }

    private function isFeature(Filesystem $files, string $feature): bool
    {
        return preg_match('/^[A-Z][A-Za-z0-9]*$/', $feature) === 1
            && ! in_array($feature, ProjectLayout::PACKAGE_ACTION_FOLDERS, true)
            && ($files->isDirectory(base_path("app/Actions/{$feature}")) || $files->isDirectory(base_path("app/Queries/{$feature}")));
    }

    /**
     * Put the file's `use` lines in the order Pint wants, which depends on the feature's name.
     */
    private function sortImports(string $contents): string
    {
        return (string) preg_replace_callback('/(?:^use [^;{]+;\n)+/m', function (array $match): string {
            $imports = explode("\n", rtrim($match[0], "\n"));
            usort($imports, strnatcasecmp(...));

            return implode("\n", $imports)."\n";
        }, $contents);
    }

    /**
     * Add the seeder to the ones `DatabaseSeeder` calls, so a fresh database gets the permissions.
     */
    private function registerSeeder(Filesystem $files, string $seeder): void
    {
        $path = base_path('database/seeders/DatabaseSeeder.php');
        $contents = $files->exists($path) ? $files->get($path) : '';
        $registered = preg_replace_callback(
            '/(\$this->call\(\[)(.*?)(,?)(\s*\]\);)/s',
            fn (array $match): string => trim($match[2]) === ''
                ? "{$match[1]}{$seeder}::class]);"
                : $match[1].$match[2].','.(str_contains($match[2], "\n") ? "\n            " : ' ')."{$seeder}::class".$match[3].$match[4],
            $contents,
            1,
            $count,
        );

        if ($count === 0) {
            $this->components->warn("DatabaseSeeder calls no list of seeders; call {$seeder} from it yourself.");

            return;
        }

        $files->put($path, (string) $registered);
        $this->components->info("Added {$seeder} to DatabaseSeeder.");
    }
}
