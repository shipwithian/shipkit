<?php

use App\Enums\SystemRole;
use App\Models\Role;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Str;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->projectPath = base_path();
    $this->scratchPath = sys_get_temp_dir().'/shipkit-feature-permissions-'.Str::uuid();

    $files = new Filesystem;
    $files->ensureDirectoryExists($this->scratchPath.'/app/Actions/Vendors');
    $files->ensureDirectoryExists($this->scratchPath.'/database/seeders');
    $files->put($this->scratchPath.'/database/seeders/DatabaseSeeder.php', "<?php\n\n\$this->call([AccessControlSeeder::class, UserPermissionSeeder::class]);\n");

    app()->setBasePath($this->scratchPath);
});

afterEach(function () {
    app()->setBasePath($this->projectPath);

    (new Filesystem)->deleteDirectory($this->scratchPath);
});

function makeVendorPermissions(mixed $test): mixed
{
    return $test->artisan('make:feature-permissions', ['feature' => 'Vendors', 'names' => ['manage vendors resource', 'approve vendors']]);
}

it('writes the enum, the seeder, the migration that runs it, and the migration test', function () {
    makeVendorPermissions($this)->assertSuccessful()->run();

    $migrations = glob($this->scratchPath.'/database/migrations/*_seed_vendor_permissions.php');
    $seeder = file_get_contents($this->scratchPath.'/database/seeders/VendorPermissionSeeder.php');
    $test = file_get_contents($this->scratchPath.'/tests/Feature/Vendors/SeedVendorPermissionsMigrationTest.php');

    expect(file_get_contents($this->scratchPath.'/app/Enums/VendorPermission.php'))
        ->toContain("    case ManageVendorsResource = 'manage vendors resource';\n    case ApproveVendors = 'approve vendors';\n")
        ->and($seeder)->toContain("use App\\Enums\\SystemRole;\nuse App\\Enums\\VendorPermission;\n")
        ->and($migrations)->toHaveCount(1)
        ->and(file_get_contents($migrations[0]))->toContain("'--class' => VendorPermissionSeeder::class")
        ->and($test)->toContain("->toContain('manage vendors resource', 'approve vendors');")
        ->and($seeder.$test.file_get_contents($migrations[0]))->not->toContain('{{');
});

it('writes a seeder and migration that give the super admin the permissions', function () {
    $this->seed(AccessControlSeeder::class);
    makeVendorPermissions($this)->assertSuccessful()->run();

    require_once $this->scratchPath.'/app/Enums/VendorPermission.php';
    require_once $this->scratchPath.'/database/seeders/VendorPermissionSeeder.php';
    (require glob($this->scratchPath.'/database/migrations/*_seed_vendor_permissions.php')[0])->up();

    expect(Role::findByName(SystemRole::SuperAdmin->value)->permissions()->pluck('name')->all())
        ->toContain('manage vendors resource', 'approve vendors');
});

it('adds the seeder to the ones DatabaseSeeder calls', function () {
    makeVendorPermissions($this)->assertSuccessful()->run();

    expect(file_get_contents($this->scratchPath.'/database/seeders/DatabaseSeeder.php'))
        ->toContain('$this->call([AccessControlSeeder::class, UserPermissionSeeder::class, VendorPermissionSeeder::class]);');
});

it('keeps a list of seeders written one to a line that way', function () {
    (new Filesystem)->put($this->scratchPath.'/database/seeders/DatabaseSeeder.php', "<?php\n\n        \$this->call([\n            AccessControlSeeder::class,\n        ]);\n");

    makeVendorPermissions($this)->assertSuccessful()->run();

    expect(file_get_contents($this->scratchPath.'/database/seeders/DatabaseSeeder.php'))
        ->toContain("\$this->call([\n            AccessControlSeeder::class,\n            VendorPermissionSeeder::class,\n        ]);");
});

it('drops the placeholder from a test folder that now holds a test', function () {
    $placeholder = $this->scratchPath.'/tests/Feature/Vendors/.gitkeep';
    (new Filesystem)->ensureDirectoryExists(dirname($placeholder));
    (new Filesystem)->put($placeholder, '');

    makeVendorPermissions($this)->assertSuccessful()->run();

    expect($placeholder)->not->toBeFile();
});

it('starts an empty list of seeders', function () {
    (new Filesystem)->put($this->scratchPath.'/database/seeders/DatabaseSeeder.php', "<?php\n\n\$this->call([]);\n");

    makeVendorPermissions($this)->assertSuccessful()->run();

    expect(file_get_contents($this->scratchPath.'/database/seeders/DatabaseSeeder.php'))
        ->toContain('$this->call([VendorPermissionSeeder::class]);');
});

it('refuses to write over a feature\'s permissions, and says how to add one', function () {
    makeVendorPermissions($this)->assertSuccessful()->run();

    makeVendorPermissions($this)
        ->expectsOutputToContain('a migration of its own')
        ->assertFailed()
        ->run();

    expect(glob($this->scratchPath.'/database/migrations/*_seed_vendor_permissions.php'))->toHaveCount(1);
});

it('refuses a feature that does not exist and a name that is not lowercase words', function (string $feature, string $name, string $message) {
    $this->artisan('make:feature-permissions', ['feature' => $feature, 'names' => [$name]])
        ->expectsOutputToContain($message)
        ->assertFailed()
        ->run();

    expect(is_dir($this->scratchPath.'/app/Enums'))->toBeFalse();
})->with([
    'an unknown feature' => ['Orders', 'manage orders resource', 'php artisan make:feature Orders'],
    'no feature' => ['', 'manage orders resource', 'There is no'],
    'a case name' => ['Vendors', 'ManageVendors', 'lowercase words'],
    'a quote' => ['Vendors', "manage vendor's resource", 'lowercase words'],
]);
