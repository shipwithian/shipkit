<?php

use App\Support\Architecture\ProjectLayout;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Str;

uses(TestCase::class);

beforeEach(function () {
    $this->projectPath = base_path();
    $this->scratchPath = sys_get_temp_dir().'/shipkit-generator-stubs-'.Str::uuid();

    $files = new Filesystem;
    $files->ensureDirectoryExists($this->scratchPath.'/app/Models');
    $files->copyDirectory(base_path('stubs'), $this->scratchPath.'/stubs');
    $files->copy(base_path('composer.json'), $this->scratchPath.'/composer.json');

    app()->setBasePath($this->scratchPath);
});

afterEach(function () {
    app()->setBasePath($this->projectPath);

    (new Filesystem)->deleteDirectory($this->scratchPath);
});

it('generates a model and its table with a UUID key', function () {
    $this->artisan('make:model', ['name' => 'Widget', '--migration' => true, '--factory' => true])->assertSuccessful()->run();

    $migrations = glob($this->scratchPath.'/database/migrations/*_create_widgets_table.php');

    expect(file_get_contents($this->scratchPath.'/app/Models/Widget.php'))
        ->toContain('use Illuminate\Database\Eloquent\Concerns\HasUuids;')
        ->toContain('    use HasUuids;')
        ->toContain('    use HasFactory;')
        ->not->toContain('{{')
        ->and($migrations)->toHaveCount(1)
        ->and(file_get_contents($migrations[0]))->toContain("\$table->uuid('id')->primary();")
        ->not->toContain('$table->id()');
});

it('generates an MCP tool that misses only its registration in a server', function () {
    $this->artisan('make:mcp-tool', ['name' => 'Billing/ListOpenInvoicesTool'])->assertSuccessful()->run();

    $path = 'app/Mcp/Tools/Billing/ListOpenInvoicesTool.php';

    expect(file_get_contents($this->scratchPath.'/'.$path))
        ->toContain("#[Name('list_open_invoices')]")
        ->toContain("#[Title('List open invoices')]")
        ->not->toContain('{{')
        ->and((new ProjectLayout($this->scratchPath))->toolConventionViolations())
        ->toBe(["{$path}: register ListOpenInvoicesTool in a server under app/Mcp/Servers, or no AI client can call it"]);
});
