<?php

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Str;

uses(TestCase::class);

beforeEach(function () {
    $this->projectPath = base_path();
    $this->scratchPath = sys_get_temp_dir().'/shipkit-make-feature-'.Str::uuid();

    $files = new Filesystem;
    $files->ensureDirectoryExists($this->scratchPath.'/.ai/rules');
    $files->copy(base_path('.ai/rules/index.md'), $this->scratchPath.'/.ai/rules/index.md');

    app()->setBasePath($this->scratchPath);
});

afterEach(function () {
    app()->setBasePath($this->projectPath);

    (new Filesystem)->deleteDirectory($this->scratchPath);
});

it('rejects a name that is not StudlyCase', function () {
    $this->artisan('make:feature', ['name' => 'billing-accounts'])
        ->expectsOutputToContain('Did you mean [BillingAccounts]?')
        ->assertFailed();

    expect(is_dir($this->scratchPath.'/app/Actions'))->toBeFalse();
});

it("refuses a folder that holds a package's own actions", function () {
    $this->artisan('make:feature', ['name' => 'Fortify'])
        ->expectsOutputToContain("package's own actions")
        ->assertFailed();

    expect(is_dir($this->scratchPath.'/app/Actions/Fortify'))->toBeFalse();
});

it('refuses to overwrite an existing feature', function (string $existing) {
    (new Filesystem)->ensureDirectoryExists($this->scratchPath."/{$existing}");

    $this->artisan('make:feature', ['name' => 'Billing'])
        ->expectsOutputToContain('already exists')
        ->assertFailed();
})->with(['app/Actions/Billing', 'app/Queries/Billing']);

it('scaffolds the Actions, Queries, feature test, and MCP tool folders and the rule file', function () {
    $this->artisan('make:feature', ['name' => 'BillingAccounts'])->assertSuccessful();

    foreach (['app/Actions', 'app/Queries', 'tests/Feature', 'app/Mcp/Tools'] as $folder) {
        expect($this->scratchPath."/{$folder}/BillingAccounts/.gitkeep")->toBeFile();
    }

    $rules = file_get_contents($this->scratchPath.'/.ai/rules/features/billing-accounts.md');

    expect($rules)
        ->toContain('# Billing Accounts')
        ->toContain('## Abilities and permissions')
        ->toContain('## AI-client tools')
        ->toContain('## Assumed')
        ->not->toContain('{{');
});

it('gives the feature a route file of its own', function () {
    $this->artisan('make:feature', ['name' => 'BillingAccounts'])->assertSuccessful()->run();

    expect(file_get_contents($this->scratchPath.'/routes/features/billing-accounts.php'))->toContain("Route::middleware(['auth', 'verified'])");
});

it('loads the rule for the feature\'s delivery code, likely model, and policy', function (string $path) {
    $this->artisan('make:feature', ['name' => 'BillingAccounts'])->assertSuccessful();

    expect(file_get_contents($this->scratchPath.'/.ai/rules/features/billing-accounts.md'))->toContain("    - '{$path}'\n")
        ->and(file_get_contents($this->scratchPath.'/.ai/rules/index.md'))->toMatch('#\| [^|\n]*'.preg_quote($path, '#').'[^|\n]*\| \.ai/rules/features/billing-accounts\.md \|#');
})->with([
    'app/Actions/BillingAccounts/**',
    'app/Queries/BillingAccounts/**',
    'app/Mcp/Tools/BillingAccounts/**',
    'app/Http/Controllers/BillingAccounts/**',
    'app/Http/Requests/BillingAccounts/**',
    'app/Http/Props/BillingAccounts/**',
    'resources/js/pages/billing-accounts/**',
    'app/Models/BillingAccount.php',
    'app/Policies/BillingAccountPolicy.php',
]);

it('leaves the MCP tool folder, rule path, and index glob out with --without-mcp', function () {
    $this->artisan('make:feature', ['name' => 'Billing', '--without-mcp' => true])->assertSuccessful();
    $this->artisan('make:feature', ['name' => 'Orders'])->assertSuccessful();

    $index = file_get_contents($this->scratchPath.'/.ai/rules/index.md');

    expect(is_dir($this->scratchPath.'/app/Mcp/Tools/Billing'))->toBeFalse()
        ->and($this->scratchPath.'/app/Mcp/Tools/Orders/.gitkeep')->toBeFile()
        ->and(file_get_contents($this->scratchPath.'/.ai/rules/features/billing.md'))->not->toContain('app/Mcp/Tools')
        ->and(file_get_contents($this->scratchPath.'/.ai/rules/features/orders.md'))->toContain("    - 'app/Mcp/Tools/Orders/**'")
        ->and($index)->toContain('app/Mcp/Tools/Orders/**')
        ->and($index)->not->toContain('app/Mcp/Tools/Billing');
});

it('refuses --mcp together with --without-mcp', function () {
    $this->artisan('make:feature', ['name' => 'Billing', '--mcp' => true, '--without-mcp' => true])
        ->expectsOutputToContain('not both')
        ->assertFailed();

    expect(is_dir($this->scratchPath.'/app/Actions'))->toBeFalse();
});

it('adds MCP tools to a feature that already exists, once', function () {
    $this->artisan('make:feature', ['name' => 'Billing', '--without-mcp' => true])->assertSuccessful();

    $this->artisan('make:feature', ['name' => 'Billing', '--mcp' => true])
        ->expectsOutputToContain('Added MCP tools to the Billing feature.')
        ->assertSuccessful();

    expect($this->scratchPath.'/app/Mcp/Tools/Billing/.gitkeep')->toBeFile()
        ->and(file_get_contents($this->scratchPath.'/.ai/rules/features/billing.md'))->toContain("    - 'app/Mcp/Tools/Billing/**'")
        ->and(file_get_contents($this->scratchPath.'/.ai/rules/index.md'))->toContain('app/Policies/BillingPolicy.php, app/Mcp/Tools/Billing/** | .ai/rules/features/billing.md |');

    $this->artisan('make:feature', ['name' => 'Billing', '--mcp' => true])
        ->expectsOutputToContain('already exists')
        ->assertFailed();

    expect(substr_count(file_get_contents($this->scratchPath.'/.ai/rules/features/billing.md'), 'app/Mcp/Tools/Billing'))->toBe(1);
});

it('points a feature without tools at --mcp instead of recreating it', function () {
    $this->artisan('make:feature', ['name' => 'Billing', '--without-mcp' => true])->assertSuccessful();

    $this->artisan('make:feature', ['name' => 'Billing'])
        ->expectsOutputToContain('make:feature Billing --mcp')
        ->assertFailed();
});

it('adds the index row after the existing feature rows', function () {
    $this->artisan('make:feature', ['name' => 'Billing'])->assertSuccessful();

    $lines = explode("\n", file_get_contents($this->scratchPath.'/.ai/rules/index.md'));
    $featureRows = array_values(array_filter($lines, fn (string $line): bool => str_contains($line, '.ai/rules/features/')));

    expect(end($featureRows))
        ->toStartWith('| app/Actions/Billing/**, app/Queries/Billing/**, ')
        ->toEndWith(' | .ai/rules/features/billing.md |');
});
