<?php

use App\Enums\SystemRole;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\UserPermissionSeeder;

it('lets the super admin, and nobody else, add members', function () {
    $this->seed(DatabaseSeeder::class);

    expect(Role::findByName(SystemRole::SuperAdmin->value)->users()->firstOrFail()->can('create', User::class))->toBeTrue()
        ->and(Permission::findByName('manage users resource')->roles()->pluck('name')->all())->toBe([SystemRole::SuperAdmin->value]);
});

it('keeps what an admin has since changed', function () {
    $this->seed(DatabaseSeeder::class);
    Role::findByName(SystemRole::SuperAdmin->value)->revokePermissionTo('manage users resource');

    $this->seed(UserPermissionSeeder::class);

    expect(Permission::findByName('manage users resource')->roles()->count())->toBe(0);
});
