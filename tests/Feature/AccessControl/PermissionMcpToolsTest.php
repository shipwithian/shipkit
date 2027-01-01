<?php

use App\Enums\SystemPermission;
use App\Mcp\Servers\AppServer;
use App\Mcp\Tools\AccessControl\CreatePermissionTool;
use App\Mcp\Tools\AccessControl\DeletePermissionTool;
use App\Mcp\Tools\AccessControl\ListPermissionsTool;
use App\Mcp\Tools\AccessControl\UpdatePermissionTool;
use App\Models\Permission;
use App\Models\Role;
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

describe('create_permission', function () {
    it('refuses signed-in users without permission management access', function () {
        AppServer::actingAs(User::factory()->create())->tool(CreatePermissionTool::class, ['name' => 'publish posts'])
            ->assertHasErrors(['This action is unauthorized.']);

        expect(Permission::query()->where('name', 'publish posts')->exists())->toBeFalse();
    });

    it('creates a permission at once, and refuses its name a second time', function () {
        $admin = userWithPermissions([SystemPermission::ManagePermissionsResource->value]);

        AppServer::actingAs($admin)->tool(CreatePermissionTool::class, ['name' => ' publish posts '])
            ->assertOk()
            ->assertStructuredContentFragment(['name' => 'publish posts', 'is_protected' => false]);

        AppServer::actingAs($admin)->tool(CreatePermissionTool::class, ['name' => 'publish posts'])
            ->assertHasErrors(['A permission with that name already exists; choose a different name.']);

        expect(Permission::query()->where('name', 'publish posts')->count())->toBe(1);
    });
});

describe('update_permission', function () {
    beforeEach(function () {
        $this->admin = userWithPermissions([SystemPermission::ManagePermissionsResource->value]);
        $this->permission = Permission::factory()->create(['name' => 'publish posts']);
    });

    it('refuses signed-in users without permission management access', function () {
        AppServer::actingAs(User::factory()->create())
            ->tool(UpdatePermissionTool::class, ['permission_id' => $this->permission->id, 'name' => 'publish articles'])
            ->assertHasErrors(['This action is unauthorized.']);
    });

    it('confirms first and then renames the permission', function () {
        $arguments = ['permission_id' => $this->permission->id, 'name' => 'publish articles'];
        $first = AppServer::actingAs($this->admin)->tool(UpdatePermissionTool::class, $arguments)
            ->assertOk()
            ->assertStructuredContentFragment(['confirmed' => false]);

        expect($this->permission->fresh()->name)->toBe('publish posts');

        AppServer::actingAs($this->admin)->tool(UpdatePermissionTool::class, [...$arguments, 'confirmation_token' => confirmationTokenFrom($first)])
            ->assertOk()
            ->assertStructuredContentFragment(['confirmed' => true, 'name' => 'publish articles']);

        expect($this->permission->fresh()->name)->toBe('publish articles');
    });

    it('refuses to rename a protected permission before asking for approval', function () {
        AppServer::actingAs($this->admin)
            ->tool(UpdatePermissionTool::class, ['permission_id' => protectedPermission()->id, 'name' => 'publish articles'])
            ->assertHasErrors(['name: '])
            ->assertDontSee('confirmation_token');
    });
});

describe('delete_permission', function () {
    beforeEach(function () {
        $this->admin = userWithPermissions([SystemPermission::ManagePermissionsResource->value]);
        $this->permission = Permission::factory()->create(['name' => 'publish posts']);
        $this->arguments = ['permission_id' => $this->permission->id];
    });

    it('refuses signed-in users without permission management access', function () {
        AppServer::actingAs(User::factory()->create())->tool(DeletePermissionTool::class, $this->arguments)
            ->assertHasErrors(['This action is unauthorized.']);
    });

    it('confirms first, deletes, and answers a repeat with the same result', function () {
        $first = AppServer::actingAs($this->admin)->tool(DeletePermissionTool::class, $this->arguments)->assertOk();

        expect($this->permission->fresh())->not->toBeNull();

        $confirmed = [...$this->arguments, 'confirmation_token' => confirmationTokenFrom($first)];

        foreach (range(1, 2) as $call) {
            AppServer::actingAs($this->admin)->tool(DeletePermissionTool::class, $confirmed)
                ->assertOk()
                ->assertStructuredContentFragment(['confirmed' => true, 'deleted_permission_name' => 'publish posts']);
        }

        expect($this->permission->fresh())->toBeNull();
    });

    it('refuses a permission a role holds before asking for approval', function () {
        Role::factory()->create()->givePermissionTo($this->permission);

        AppServer::actingAs($this->admin)->tool(DeletePermissionTool::class, $this->arguments)
            ->assertHasErrors(['permission: '])
            ->assertDontSee('confirmation_token');
    });

    it('refuses a protected permission before asking for approval', function () {
        AppServer::actingAs($this->admin)->tool(DeletePermissionTool::class, ['permission_id' => protectedPermission()->id])
            ->assertHasErrors(['permission: '])
            ->assertDontSee('confirmation_token');
    });

    it('still refuses a permission a role took after the summary', function () {
        $token = confirmationTokenFrom(AppServer::actingAs($this->admin)->tool(DeletePermissionTool::class, $this->arguments));
        Role::factory()->create()->givePermissionTo($this->permission);

        AppServer::actingAs($this->admin)->tool(DeletePermissionTool::class, [...$this->arguments, 'confirmation_token' => $token])
            ->assertHasErrors(['permission: ']);

        expect($this->permission->fresh())->not->toBeNull();
    });
});
