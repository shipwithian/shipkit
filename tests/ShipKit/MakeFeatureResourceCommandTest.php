<?php

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Str;

uses(TestCase::class);

beforeEach(function () {
    $this->projectPath = base_path();
    $this->scratchPath = sys_get_temp_dir().'/shipkit-make-resource-'.Str::uuid();

    $files = new Filesystem;
    $files->ensureDirectoryExists($this->scratchPath.'/.ai/rules');
    $files->copy(base_path('.ai/rules/index.md'), $this->scratchPath.'/.ai/rules/index.md');
    $files->ensureDirectoryExists($this->scratchPath.'/database/seeders');
    $files->copy(base_path('database/seeders/DatabaseSeeder.php'), $this->scratchPath.'/database/seeders/DatabaseSeeder.php');

    app()->setBasePath($this->scratchPath);
});

afterEach(function () {
    app()->setBasePath($this->projectPath);

    (new Filesystem)->deleteDirectory($this->scratchPath);
});

it('refuses what it cannot write, before writing anything', function (array $arguments, string $message) {
    $this->artisan('make:feature-resource', $arguments)->expectsOutputToContain($message)->assertFailed();

    expect(is_dir($this->scratchPath.'/app'))->toBeFalse();
})->with([
    'a feature that is not StudlyCase' => [['feature' => 'rentals', 'model' => 'Item', 'fields' => ['name:string']], 'The feature is in StudlyCase'],
    'a plural record' => [['feature' => 'Rentals', 'model' => 'Items', 'fields' => ['name:string']], 'Name the record in the singular'],
    'an unknown type' => [['feature' => 'Rentals', 'model' => 'Item', 'fields' => ['name:string', 'price:money']], 'Types: string, text, email, integer, date'],
    'a name every record has' => [['feature' => 'Rentals', 'model' => 'Item', 'fields' => ['name:string', 'id:integer']], 'is taken'],
    'an optional first field' => [['feature' => 'Rentals', 'model' => 'Item', 'fields' => ['name:string:optional']], 'The first field names the record'],
    'a unique field that is not the first' => [['feature' => 'Rentals', 'model' => 'Item', 'fields' => ['name:string', 'code:string:unique']], 'Only the first field can be unique'],
    'a field given twice' => [['feature' => 'Rentals', 'model' => 'Item', 'fields' => ['name:string', 'name:text']], 'Two fields have the same name'],
]);

it('writes the whole feature, with nothing left to fill in', function () {
    $this->artisan('make:feature-resource', [
        'feature' => 'Rentals',
        'model' => 'EquipmentItem',
        'fields' => ['item_name:string', 'notes:text:optional', 'due_on:date'],
    ])->assertSuccessful();

    foreach ((new Filesystem)->allFiles($this->scratchPath) as $file) {
        expect($file->getContents())->not->toMatch('/\{\{ [A-Za-z ]+ \}\}/');
    }

    expect(file_get_contents($this->scratchPath.'/routes/features/rentals.php'))
        ->toContain("Route::resource('equipment-items', EquipmentItemController::class)->only(['index', 'store', 'update', 'destroy']);")
        ->and(file_get_contents($this->scratchPath.'/app/Models/EquipmentItem.php'))->toContain('@property CarbonImmutable $due_on')
        ->and(file_get_contents($this->scratchPath.'/app/Concerns/EquipmentItemValidationRules.php'))->toContain("'notes' => ['nullable', 'string', 'max:5000'],")
        ->and(file_get_contents($this->scratchPath.'/.ai/rules/features/rentals.md'))
        ->toContain("- 'app/Models/EquipmentItem.php'")
        ->toContain("- 'resources/js/pages/equipment-items/**'")
        ->toContain('- Actions: `CreateEquipmentItemAction`')
        ->toContain('`delete_equipment_item` is consequential');
});

it('archives instead of deleting, and guards a unique name, when asked', function () {
    $this->artisan('make:feature-resource', [
        'feature' => 'Suppliers',
        'model' => 'Supplier',
        'fields' => ['name:string:unique', 'email:email:optional'],
        '--archive' => true,
    ])->assertSuccessful();

    $written = collect((new Filesystem)->allFiles($this->scratchPath));

    expect($written->filter(fn (SplFileInfo $file): bool => str_contains($file->getFilename(), 'Delete')))->toBeEmpty()
        ->and($written->filter(fn (SplFileInfo $file): bool => preg_match('/\{\{[#^\/]/', (string) file_get_contents($file->getPathname())) === 1))->toBeEmpty()
        ->and(file_get_contents($this->scratchPath.'/routes/features/suppliers.php'))
        ->toContain("Route::put('suppliers/{supplier}/archive', [SupplierController::class, 'archive'])->name('suppliers.archive');")
        ->not->toContain('destroy')
        ->and(file_get_contents($this->scratchPath.'/.ai/rules/features/suppliers.md'))
        ->toContain('| `SupplierNameAlreadyTaken` |')
        ->toContain('`SupplierPermission::ArchiveSuppliers`');
});

it('overwrites nothing when part of the feature exists', function () {
    $model = $this->scratchPath.'/app/Models/Item.php';
    (new Filesystem)->ensureDirectoryExists(dirname($model));
    file_put_contents($model, 'mine');

    $this->artisan('make:feature-resource', ['feature' => 'Rentals', 'model' => 'Item', 'fields' => ['name:string']])
        ->expectsOutputToContain('app/Models/Item.php')
        ->assertFailed();

    expect(file_get_contents($model))->toBe('mine')
        ->and(is_dir($this->scratchPath.'/app/Actions'))->toBeFalse();
});
