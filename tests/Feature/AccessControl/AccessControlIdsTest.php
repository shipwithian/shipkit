<?php

use App\Actions\AccessControl\SyncRolePermissionsAction;
use App\Actions\AccessControl\SyncUserRolesAction;
use App\Enums\SystemPermission;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\Channel;

it('answers 404 for an id that is not a UUID', function (string $method, string $uri) {
    $actor = userWithPermissions(array_column(SystemPermission::cases(), 'value'));

    $this->actingAs($actor)->call($method, $uri)->assertNotFound();
})->with([
    'a role' => ['DELETE', '/settings/roles/1'],
    'a role\'s permissions' => ['GET', '/settings/roles/1/permissions'],
    'a permission' => ['DELETE', '/settings/permissions/1'],
    'a user' => ['PUT', '/settings/users/1/roles'],
]);

it('rejects a role or permission id that is not a UUID', function () {
    $actor = userWithPermissions(array_column(SystemPermission::cases(), 'value'));

    $this->actingAs($actor)
        ->put(route('users.roles.update', User::factory()->create()), ['roles' => ['1']])
        ->assertSessionHasErrors('roles.0');

    $this->actingAs($actor)
        ->put(route('roles.permissions.update', Role::factory()->create()), ['permissions' => ['1']])
        ->assertSessionHasErrors('permissions.0');
});

it('treats an uppercase id as the same record', function () {
    $actor = userWithPermissions([SystemPermission::AssignRoles->value]);
    $permission = Permission::factory()->create();
    $role = Role::factory()->create();
    $role->givePermissionTo($permission);
    $user = User::factory()->create();
    $user->assignRole($role);

    // The actor lacks the role's permission, so reading this as a change would be refused.
    app(SyncUserRolesAction::class)->handle($actor, $user, [strtoupper($role->id)], app(Channel::class));
    app(SyncRolePermissionsAction::class)->handle($role, [strtoupper($permission->id)], app(Channel::class));

    expect($user->fresh()->roles->modelKeys())->toBe([$role->id])
        ->and($role->fresh()->permissions->modelKeys())->toBe([$permission->id]);
});
