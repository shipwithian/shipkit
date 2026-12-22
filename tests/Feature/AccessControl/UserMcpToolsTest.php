<?php

use App\Enums\SystemPermission;
use App\Mcp\Servers\AppServer;
use App\Mcp\Servers\PublicServer;
use App\Mcp\Tools\AccessControl\ListUsersTool;
use App\Mcp\Tools\AccessControl\SyncUserRolesTool;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;

describe('list_users', function () {
    it('refuses signed-in users without user or role-assignment permission', function () {
        AppServer::actingAs(User::factory()->create())->tool(ListUsersTool::class)
            ->assertHasErrors(['This action is unauthorized.']);
    });

    it('is not available on the public MCP server', function () {
        PublicServer::tool(ListUsersTool::class)->assertHasErrors();
    });

    it('lists users with their roles and supports search, role_id, and pagination', function () {
        $admin = userWithPermissions([SystemPermission::AssignRoles->value]);
        $role = Role::factory()->create(['name' => 'qa-lead']);
        $target = User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);
        $target->assignRole($role);
        User::factory()->create(['name' => 'Grace Hopper', 'email' => 'grace@example.com']);

        AppServer::actingAs($admin)->tool(ListUsersTool::class, ['search' => 'Ada', 'role_id' => $role->id])
            ->assertOk()
            ->assertExactStructuredContentStructure([
                'users' => ['*' => ['id', 'name', 'email', 'email_verified', 'is_protected', 'roles' => ['*' => ['id', 'name']]]],
                'pagination' => ['current_page', 'last_page', 'total'],
            ])
            ->assertStructuredContentFragment([
                'id' => $target->id,
                'name' => 'Ada Lovelace',
                'email' => 'ada@example.com',
            ])
            ->assertStructuredContentFragment(['total' => 1])
            ->assertDontSee('Grace Hopper');
    });

    it('refuses a role_id that is not a role, as the users page does', function (string $roleId) {
        AppServer::actingAs(userWithPermissions([SystemPermission::AssignRoles->value]))
            ->tool(ListUsersTool::class, ['role_id' => $roleId])
            ->assertHasErrors(['Send role_id as the id of a role from list_roles.']);
    })->with([
        'an unknown id' => ['00000000-0000-7000-8000-000000000000'],
        'not a UUID' => ['1'],
    ]);
});

describe('sync_user_roles', function () {
    it('refuses signed-in users without role assignment access', function () {
        $target = User::factory()->create();

        AppServer::actingAs(User::factory()->create())->tool(SyncUserRolesTool::class, [
            'user_id' => $target->id,
            'role_ids' => [],
        ])->assertHasErrors(['This action is unauthorized.']);
    });

    it('confirms first and then syncs the user roles', function () {
        $admin = userWithPermissions([SystemPermission::AssignRoles->value, SystemPermission::AssignPermissions->value]);
        $role = Role::factory()->create(['name' => 'reviewer']);
        $target = User::factory()->create(['name' => 'Target User']);

        $arguments = ['user_id' => $target->id, 'role_ids' => [$role->id]];
        $first = AppServer::actingAs($admin)->tool(SyncUserRolesTool::class, $arguments)
            ->assertOk()
            ->assertStructuredContentFragment(['confirmed' => false]);

        expect($target->fresh()->hasRole('reviewer'))->toBeFalse();

        $token = confirmationTokenFrom($first);

        AppServer::actingAs($admin)->tool(SyncUserRolesTool::class, [...$arguments, 'confirmation_token' => $token])
            ->assertOk()
            ->assertStructuredContentFragment([
                'confirmed' => true,
                'user_id' => $target->id,
            ]);

        expect($target->fresh()->hasRole('reviewer'))->toBeTrue();
    });

    it('reports domain exception when actor tries to assign a role exceeding their permissions', function () {
        $actor = userWithPermissions([SystemPermission::AssignRoles->value]);
        $privilegedRole = Role::factory()->create(['name' => 'high-priv']);
        $privilegedRole->givePermissionTo(Permission::factory()->create(['name' => 'secret power']));
        $target = User::factory()->create();

        $arguments = ['user_id' => $target->id, 'role_ids' => [$privilegedRole->id]];
        $first = AppServer::actingAs($actor)->tool(SyncUserRolesTool::class, $arguments);
        $token = confirmationTokenFrom($first);

        AppServer::actingAs($actor)->tool(SyncUserRolesTool::class, [...$arguments, 'confirmation_token' => $token])
            ->assertHasErrors();
    });
});
