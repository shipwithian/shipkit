<?php

use App\Actions\AccessControl\SyncRolePermissionsAction;
use App\Models\Permission;
use App\Models\Role;
use App\Support\Channel;

it('treats an uppercase id as the permission the role already holds', function () {
    $permission = Permission::factory()->create();
    $role = Role::factory()->create();
    $role->givePermissionTo($permission);

    app(SyncRolePermissionsAction::class)->handle($role, [strtoupper($permission->id)], Channel::web());

    expect($role->fresh()->permissions->modelKeys())->toBe([$permission->id]);
});
