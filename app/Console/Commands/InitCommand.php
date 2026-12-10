<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ReadsStringOptions;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Configures a fresh project created from ShipKit in one pass: renames the package in
 * `composer.json`, writes `APP_NAME`, `APP_URL`, and `DB_*` defaults to `.env`, updates
 * `APP_NAME` in `.env.example`, and prints the remaining day-one setup commands.
 */
#[Signature('shipkit:init
    {--name= : Application name written to APP_NAME in .env and .env.example}
    {--package= : Composer package name (vendor/project) written to composer.json}
    {--description= : Project description written to composer.json}
    {--url= : Application URL written to APP_URL in .env}
    {--db= : Database connection (sqlite, pgsql, mysql) written to DB_CONNECTION in .env}')]
#[Description('Configure a fresh ShipKit project (composer.json, .env, and database defaults)')]
class InitCommand extends Command
{
    use ReadsStringOptions;

    /** @var list<string> */
    public const array DATABASE_DRIVERS = ['sqlite', 'pgsql', 'mysql'];

    private const string PACKAGE_PATTERN = '/^[a-z0-9]([_.-]?[a-z0-9]+)*\/[a-z0-9](([_.]|-{1,2})?[a-z0-9]+)*$/';

    private const string TEMPLATE_APP_NAME = 'Shipkit';

    private const string TEMPLATE_PACKAGE = 'shipwithian/shipkit';

    public function handle(): int
    {
        try {
            $composer = $this->readComposer();
            $slug = Str::slug(basename(base_path())) ?: 'app';

            $defaultName = $this->customizedOrDefault($this->readEnvValue('APP_NAME'), self::TEMPLATE_APP_NAME, Str::headline($slug));
            $currentPackage = is_string($composer['name'] ?? null) ? $composer['name'] : null;
            $defaultPackage = $this->customizedOrDefault($currentPackage, self::TEMPLATE_PACKAGE, "app/{$slug}");
            $defaultDescription = is_string($composer['description'] ?? null) ? $composer['description'] : '';
            $defaultUrl = $this->readEnvValue('APP_URL') ?? 'http://localhost:8000';
            $defaultDb = $this->readEnvValue('DB_CONNECTION');
            $defaultDb = in_array($defaultDb, self::DATABASE_DRIVERS, true) ? $defaultDb : 'sqlite';

            $name = $this->resolveInput('name', 'Application name', $defaultName);
            $package = $this->resolveInput('package', 'Composer package name (vendor/project)', $defaultPackage);
            $description = $this->resolveInput('description', 'Project description', $defaultDescription);
            $url = $this->resolveInput('url', 'Application URL', $defaultUrl);
            $db = $this->resolveChoice('db', 'Database connection', self::DATABASE_DRIVERS, $defaultDb);

            $this->validateInputs($name, $package, $url, $db);

            $this->updateComposer($composer, $package, $description);
            $this->updateEnvironment($name, $package, $url, $db, $slug);
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Initialized {$name} ({$package}) using {$db}.");
        $this->components->bulletList([
            'Run migrations and seed defaults: php artisan migrate --seed',
            'Connect your GitHub remote and run: php artisan shipkit:doctor --fix',
            'Start the development processes: composer dev',
        ]);

        return self::SUCCESS;
    }

    /**
     * @return array<string, mixed>
     */
    private function readComposer(): array
    {
        $path = base_path('composer.json');

        if (! is_file($path)) {
            throw new RuntimeException('composer.json was not found in the project root.');
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        if (! is_array($decoded)) {
            throw new RuntimeException('composer.json could not be parsed as JSON.');
        }

        return $decoded;
    }

    private function customizedOrDefault(?string $existing, string $templateValue, string $fallback): string
    {
        return $existing !== null && $existing !== '' && $existing !== $templateValue
            ? $existing
            : $fallback;
    }

    private function resolveInput(string $option, string $question, string $default): string
    {
        $value = $this->stringOption($option);

        if ($value !== null) {
            return trim($value);
        }

        if (! $this->input->isInteractive()) {
            return $default;
        }

        $answer = $this->ask($question, $default);

        return is_scalar($answer) ? trim((string) $answer) : $default;
    }

    /**
     * @param  list<string>  $choices
     */
    private function resolveChoice(string $option, string $question, array $choices, string $default): string
    {
        $value = $this->stringOption($option);

        if ($value !== null) {
            return strtolower(trim($value));
        }

        if (! $this->input->isInteractive()) {
            return $default;
        }

        $answer = $this->choice($question, $choices, $default);

        return is_scalar($answer) ? strtolower(trim((string) $answer)) : $default;
    }

    private function validateInputs(string $name, string $package, string $url, string $db): void
    {
        if ($name === '') {
            throw new RuntimeException('Application name cannot be empty.');
        }

        if (preg_match(self::PACKAGE_PATTERN, $package) !== 1) {
            throw new RuntimeException("Package name \"{$package}\" must match Composer's vendor/name format (lowercase letters, digits, hyphens, dots, underscores).");
        }

        if (! in_array($db, self::DATABASE_DRIVERS, true)) {
            throw new RuntimeException("Unsupported database driver \"{$db}\". Choose one of: ".implode(', ', self::DATABASE_DRIVERS).'.');
        }

        if (filter_var($url, FILTER_VALIDATE_URL) === false || ! preg_match('/^https?:\/\//i', $url)) {
            throw new RuntimeException("Application URL \"{$url}\" must be a valid http:// or https:// URL.");
        }
    }

    /**
     * @param  array<string, mixed>  $composer
     */
    private function updateComposer(array $composer, string $package, string $description): void
    {
        $composer['name'] = $package;

        if ($description !== '') {
            $composer['description'] = $description;
        }

        $encoded = json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($encoded === false) {
            throw new RuntimeException('Could not encode updated composer.json.');
        }

        File::put(base_path('composer.json'), $encoded."\n");
    }

    private function updateEnvironment(string $name, string $package, string $url, string $db, string $slug): void
    {
        $envPath = base_path('.env');
        $examplePath = base_path('.env.example');

        if (! is_file($envPath) && is_file($examplePath)) {
            File::copy($examplePath, $envPath);
        }

        $formattedName = $this->formatEnvValue($name);

        if (is_file($examplePath)) {
            $example = $this->setEnvKey((string) file_get_contents($examplePath), 'APP_NAME', $formattedName);
            File::put($examplePath, $example);
        }

        if (! is_file($envPath)) {
            return;
        }

        $env = (string) file_get_contents($envPath);
        $env = $this->setEnvKey($env, 'APP_NAME', $formattedName);
        $env = $this->setEnvKey($env, 'APP_URL', $url);
        $env = $this->setEnvKey($env, 'DB_CONNECTION', $db);

        if ($db === 'sqlite') {
            $sqlite = base_path('database/database.sqlite');
            File::ensureDirectoryExists(dirname($sqlite));

            if (! is_file($sqlite)) {
                File::put($sqlite, '');
            }

            foreach (['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'] as $key) {
                $env = $this->commentEnvKey($env, $key);
            }
        } else {
            foreach ($this->databaseDefaults($db, $package, $slug) as $key => $value) {
                $env = $this->setEnvKey($env, $key, $value, uncomment: true);
            }
        }

        File::put($envPath, $env);
    }

    /**
     * @return array<string, string>
     */
    private function databaseDefaults(string $db, string $package, string $slug): array
    {
        $projectSegment = Str::slug(Str::after($package, '/'), '_');
        $database = $projectSegment !== '' ? $projectSegment : str_replace('-', '_', $slug);

        return $db === 'pgsql'
            ? ['DB_HOST' => '127.0.0.1', 'DB_PORT' => '5432', 'DB_DATABASE' => $database, 'DB_USERNAME' => 'postgres', 'DB_PASSWORD' => '']
            : ['DB_HOST' => '127.0.0.1', 'DB_PORT' => '3306', 'DB_DATABASE' => $database, 'DB_USERNAME' => 'root', 'DB_PASSWORD' => ''];
    }

    private function readEnvValue(string $key): ?string
    {
        foreach ([base_path('.env'), base_path('.env.example')] as $path) {
            if (! is_file($path)) {
                continue;
            }

            $contents = (string) file_get_contents($path);

            if (preg_match('/^'.preg_quote($key, '/').'=(.*)$/m', $contents, $match) === 1) {
                $raw = trim($match[1]);

                if (strlen($raw) >= 2 && $raw[0] === '"' && str_ends_with($raw, '"')) {
                    return str_replace(['\\$', '\\"', '\\\\'], ['$', '"', '\\'], substr($raw, 1, -1));
                }

                return trim($raw, "'");
            }
        }

        return null;
    }

    private function formatEnvValue(string $value): string
    {
        if (preg_match('/[\s#"\'\\\\$]/', $value) === 1) {
            return '"'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $value).'"';
        }

        return $value;
    }

    private function setEnvKey(string $contents, string $key, string $value, bool $uncomment = false): string
    {
        $quoted = preg_quote($key, '/');
        $pattern = $uncomment ? '/^(?:#\s*)?'.$quoted.'=.*$/m' : '/^'.$quoted.'=.*$/m';

        if (preg_match($pattern, $contents) === 1) {
            return (string) preg_replace_callback($pattern, fn (): string => "{$key}={$value}", $contents, 1);
        }

        return rtrim($contents, "\n")."\n{$key}={$value}\n";
    }

    private function commentEnvKey(string $contents, string $key): string
    {
        $quoted = preg_quote($key, '/');

        return (string) preg_replace('/^('.$quoted.'=.*)$/m', '# $1', $contents, 1);
    }
}
