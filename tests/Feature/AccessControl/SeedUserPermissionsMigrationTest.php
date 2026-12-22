<?php

use App\Enums\SystemRole;
use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Database\Migrations\Migration;

function seedUserPermissionsMigration(): Migration
{
    return require collect(glob(database_path('migrations/*_seed_user_permissions.php')))->sole();
}

it('creates the permission to manage users and grants it to the super admin in a database that is set up', function () {
    $this->seed(AccessControlSeeder::class);

    seedUserPermissionsMigration()->up();

    expect(Role::findByName(SystemRole::SuperAdmin->value)->hasPermissionTo('manage users resource'))->toBeTrue();
});

it('leaves a database that is not set up yet alone', function () {
    seedUserPermissionsMigration()->up();

    expect(Permission::query()->where('name', 'manage users resource')->exists())->toBeFalse();
});
