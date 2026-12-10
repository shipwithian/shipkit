<?php

use Dotenv\Dotenv;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\File;

uses(TestCase::class);

beforeEach(function () {
    $this->originalBasePath = base_path();
});

afterEach(function () {
    $current = base_path();
    app()->setBasePath($this->originalBasePath);

    if (str_starts_with(dirname($current), sys_get_temp_dir().'/shipkit-init-')) {
        File::deleteDirectory(dirname($current));
    }
});

/**
 * Point the application at a scratch project directory containing composer.json and .env.example.
 */
function initScratchProject(string $folder = 'acme-shop', bool $withEnv = true): string
{
    $basePath = sys_get_temp_dir().'/shipkit-init-'.bin2hex(random_bytes(4))."/{$folder}";
    File::ensureDirectoryExists($basePath);

    $composer = (string) json_encode([
        'name' => 'shipwithian/shipkit',
        'type' => 'project',
        'description' => 'The starter kit for building Laravel applications.',
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";

    $envExample = <<<'ENV'
APP_NAME=Shipkit
APP_URL=http://localhost:8000

DB_CONNECTION=sqlite
# DB_HOST=127.0.0.1
# DB_PORT=3306
# DB_DATABASE=shipkit
# DB_USERNAME=root
# DB_PASSWORD=
ENV;

    File::put("{$basePath}/composer.json", $composer);
    File::put("{$basePath}/.env.example", $envExample."\n");

    if ($withEnv) {
        File::put("{$basePath}/.env", $envExample."\n");
    }

    app()->setBasePath($basePath);

    return $basePath;
}

it('updates composer.json, .env, and .env.example non-interactively for postgres', function () {
    $project = initScratchProject('acme-shop');

    $this->artisan('shipkit:init', [
        '--name' => 'Acme Shop',
        '--package' => 'acme/shop',
        '--description' => 'Online storefront for Acme.',
        '--url' => 'https://acme.test',
        '--db' => 'pgsql',
        '--no-interaction' => true,
    ])
        ->expectsOutputToContain('Initialized Acme Shop (acme/shop) using pgsql.')
        ->assertSuccessful();

    $composer = json_decode(File::get("{$project}/composer.json"), true);
    $env = File::get("{$project}/.env");
    $example = File::get("{$project}/.env.example");

    expect($composer['name'])->toBe('acme/shop')
        ->and($composer['description'])->toBe('Online storefront for Acme.')
        ->and($env)->toContain('APP_NAME="Acme Shop"')
        ->and($env)->toContain('APP_URL=https://acme.test')
        ->and($env)->toContain('DB_CONNECTION=pgsql')
        ->and($env)->toContain("\nDB_HOST=127.0.0.1\n")
        ->and($env)->toContain("\nDB_PORT=5432\n")
        ->and($env)->toContain("\nDB_DATABASE=shop\n")
        ->and($env)->toContain("\nDB_USERNAME=postgres\n")
        ->and($example)->toContain('APP_NAME="Acme Shop"');
});

it('creates .env from .env.example and creates database.sqlite when configured for sqlite', function () {
    $project = initScratchProject('cafe-app', withEnv: false);

    $this->artisan('shipkit:init', [
        '--name' => 'Cafe',
        '--package' => 'acme/cafe',
        '--db' => 'sqlite',
        '--no-interaction' => true,
    ])->assertSuccessful();

    $env = File::get("{$project}/.env");

    expect(is_file("{$project}/database/database.sqlite"))->toBeTrue()
        ->and($env)->toContain('APP_NAME=Cafe')
        ->and($env)->toContain('DB_CONNECTION=sqlite')
        ->and($env)->toContain('# DB_HOST=127.0.0.1');
});

it('configures mysql defaults when --db=mysql is selected', function () {
    $project = initScratchProject('billing-api');

    $this->artisan('shipkit:init', [
        '--db' => 'mysql',
        '--no-interaction' => true,
    ])->assertSuccessful();

    $composer = json_decode(File::get("{$project}/composer.json"), true);
    $env = File::get("{$project}/.env");

    expect($composer['name'])->toBe('app/billing-api')
        ->and($env)->toContain('APP_NAME="Billing Api"')
        ->and($env)->toContain('DB_CONNECTION=mysql')
        ->and($env)->toContain("\nDB_PORT=3306\n")
        ->and($env)->toContain("\nDB_DATABASE=billing_api\n")
        ->and($env)->toContain("\nDB_USERNAME=root\n");
});

it('prompts interactively when options are omitted', function () {
    $project = initScratchProject('roaster');

    $this->artisan('shipkit:init')
        ->expectsQuestion('Application name', 'Roaster HQ')
        ->expectsQuestion('Composer package name (vendor/project)', 'roaster/hq')
        ->expectsQuestion('Project description', 'Roastery operations app.')
        ->expectsQuestion('Application URL', 'http://roaster.test')
        ->expectsChoice('Database connection', 'sqlite', ['sqlite', 'pgsql', 'mysql'])
        ->assertSuccessful();

    $composer = json_decode(File::get("{$project}/composer.json"), true);

    expect($composer['name'])->toBe('roaster/hq')
        ->and($composer['description'])->toBe('Roastery operations app.')
        ->and(File::get("{$project}/.env"))->toContain('APP_NAME="Roaster HQ"')
        ->and(File::get("{$project}/.env"))->toContain('APP_URL=http://roaster.test');
});

it('preserves dollar signs, quotes, and backslashes when writing APP_NAME to .env', function () {
    $project = initScratchProject('acme-shop');

    $this->artisan('shipkit:init', [
        '--name' => 'Shop $1 "Roasters" \\ Co',
        '--package' => 'acme/shop',
        '--db' => 'sqlite',
        '--no-interaction' => true,
    ])->assertSuccessful();

    $env = File::get("{$project}/.env");
    $example = File::get("{$project}/.env.example");
    $expected = 'APP_NAME="Shop \$1 \"Roasters\" \\\\ Co"';

    expect($env)->toContain($expected)
        ->and($example)->toContain($expected)
        ->and(Dotenv::parse($env)['APP_NAME'])->toBe('Shop $1 "Roasters" \\ Co');
});

it('preserves a customized APP_NAME on re-run without --name', function () {
    $project = initScratchProject('acme-shop');
    $name = 'Shop $1 "Roasters" \\ Co';
    $expected = 'APP_NAME="Shop \$1 \"Roasters\" \\\\ Co"';

    $this->artisan('shipkit:init', [
        '--name' => $name,
        '--package' => 'acme/shop',
        '--db' => 'sqlite',
        '--no-interaction' => true,
    ])->assertSuccessful();

    $this->artisan('shipkit:init', [
        '--db' => 'sqlite',
        '--no-interaction' => true,
    ])->assertSuccessful();

    $env = File::get("{$project}/.env");
    $example = File::get("{$project}/.env.example");

    expect($env)->toContain($expected)
        ->and($example)->toContain($expected)
        ->and(Dotenv::parse($env)['APP_NAME'])->toBe($name);
});

it('refuses invalid options without modifying composer.json or .env', function (array $options, string $error) {
    $project = initScratchProject('acme-shop');
    $composerBefore = File::get("{$project}/composer.json");
    $envBefore = File::get("{$project}/.env");

    $this->artisan('shipkit:init', [...$options, '--no-interaction' => true])
        ->expectsOutputToContain($error)
        ->assertFailed();

    expect(File::get("{$project}/composer.json"))->toBe($composerBefore)
        ->and(File::get("{$project}/.env"))->toBe($envBefore);
})->with([
    'empty name' => [['--name' => '   '], 'Application name cannot be empty'],
    'invalid package' => [['--package' => 'NotValid'], 'vendor/name format'],
    'unsupported db' => [['--db' => 'oracle'], 'Unsupported database driver'],
    'invalid url' => [['--url' => 'not-a-url'], 'must be a valid http:// or https:// URL'],
]);
