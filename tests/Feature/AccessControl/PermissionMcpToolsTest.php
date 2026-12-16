<?php

use App\Enums\SystemPermission;
use App\Mcp\Servers\AppServer;
use App\Mcp\Tools\AccessControl\ListPermissionsTool;
use App\Models\Permission;
use App\Models\User;

describe('list_permissions', function () {
    it('refuses signed-in users without permission management access', function () {
        AppServer::actingAs(User::factory()->create())->tool(ListPermissionsTool::class)
            ->assertHasErrors(['This action is unauthorized.']);
    });

    it('lists permissions with search and pagination', function () {
        $admin = userWithPermissions([SystemPermission::ManagePermissionsResource->value]);
        $perm = Permission::factory()->create(['name' => 'export reports']);

        AppServer::actingAs($admin)->tool(ListPermissionsTool::class, ['search' => 'export'])
            ->assertOk()
            ->assertExactStructuredContentStructure([
                'permissions' => ['*' => ['id', 'name', 'is_protected', 'roles_count', 'users_count']],
                'pagination' => ['current_page', 'last_page', 'total'],
            ])
            ->assertStructuredContentFragment([
                'id' => $perm->id,
                'name' => 'export reports',
                'is_protected' => false,
            ])
            ->assertStructuredContentFragment(['total' => 1]);
    });
});
