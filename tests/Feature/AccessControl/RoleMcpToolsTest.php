<?php

use App\Enums\SystemPermission;
use App\Mcp\Servers\AppServer;
use App\Mcp\Tools\AccessControl\CreateRoleTool;
use App\Mcp\Tools\AccessControl\DeleteRoleTool;
use App\Mcp\Tools\AccessControl\GetRoleTool;
use App\Mcp\Tools\AccessControl\SyncRolePermissionsTool;
use App\Mcp\Tools\AccessControl\UpdateRoleTool;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Log;

describe('create_role', function () {
    it('refuses signed-in users without role management access', function () {
        AppServer::actingAs(User::factory()->create())->tool(CreateRoleTool::class, ['name' => 'auditor'])
            ->assertHasErrors(['This action is unauthorized.']);
    });

    it('creates a new role and validates uniqueness', function () {
        $admin = userWithPermissions([SystemPermission::ManageRolesResource->value]);

        AppServer::actingAs($admin)->tool(CreateRoleTool::class, ['name' => 'auditor'])
            ->assertOk()
            ->assertStructuredContentFragment([
                'name' => 'auditor',
                'is_protected' => false,
            ]);

        expect(Role::query()->where('name', 'auditor')->exists())->toBeTrue();

        AppServer::actingAs($admin)->tool(CreateRoleTool::class, ['name' => 'auditor'])
            ->assertHasErrors(['A role with that name already exists; choose a different name.']);
    });

    it('trims the name before checking it is unique, as the web form does', function () {
        Role::create(['name' => 'auditor', 'guard_name' => 'web']);

        AppServer::actingAs(userWithPermissions([SystemPermission::ManageRolesResource->value]))
            ->tool(CreateRoleTool::class, ['name' => '  auditor  '])
            ->assertHasErrors(['A role with that name already exists; choose a different name.']);

        expect(Role::query()->where('name', 'auditor')->count())->toBe(1);
    });

    it('logs the acting MCP client channel when creating a role', function () {
        Log::spy();

        $admin = userWithPermissions([SystemPermission::ManageRolesResource->value]);
        $token = connectedAppAccessToken($admin, oauthApp('Claude'));

        mcpRequest($token, 'tools/call', ['name' => 'create_role', 'arguments' => ['name' => 'mcp-auditor']])
            ->assertOk()
            ->assertJsonPath('result.isError', false);

        Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context): bool => $message === 'Role created via MCP (Claude).'
            && $context['role_name'] === 'mcp-auditor'
            && $context['channel']['kind'] === 'mcp'
            && $context['channel']['client_name'] === 'Claude')->once();
    });
});

describe('delete_role', function () {
    it('refuses signed-in users without role management access', function () {
        $role = Role::factory()->create();

        AppServer::actingAs(User::factory()->create())->tool(DeleteRoleTool::class, ['role_id' => $role->id])
            ->assertHasErrors(['This action is unauthorized.']);
    });

    it('confirms first and then deletes an unused role', function () {
        $admin = userWithPermissions([SystemPermission::ManageRolesResource->value]);
        $role = Role::factory()->create(['name' => 'temp-role']);

        $first = AppServer::actingAs($admin)->tool(DeleteRoleTool::class, ['role_id' => $role->id])
            ->assertOk()
            ->assertStructuredContentFragment(['confirmed' => false]);

        expect(Role::query()->whereKey($role->id)->exists())->toBeTrue();

        $token = confirmationTokenFrom($first);

        AppServer::actingAs($admin)->tool(DeleteRoleTool::class, [
            'role_id' => $role->id,
            'confirmation_token' => $token,
        ])
            ->assertOk()
            ->assertStructuredContentFragment([
                'confirmed' => true,
                'deleted_role_id' => $role->id,
                'deleted_role_name' => 'temp-role',
            ]);

        expect(Role::query()->whereKey($role->id)->exists())->toBeFalse();
    });

    it('reports domain exceptions when trying to delete a role in use', function () {
        $admin = userWithPermissions([SystemPermission::ManageRolesResource->value]);
        $role = Role::factory()->create(['name' => 'in-use-role']);
        User::factory()->create()->assignRole($role);

        AppServer::actingAs($admin)->tool(DeleteRoleTool::class, ['role_id' => $role->id])
            ->assertHasErrors(['role: Remove this role from all users before deleting it.'])
            ->assertDontSee('confirmation_token');
    });

    it('refuses a protected role before asking for approval', function () {
        AppServer::actingAs(userWithPermissions([SystemPermission::ManageRolesResource->value]))
            ->tool(DeleteRoleTool::class, ['role_id' => protectedRole()->id])
            ->assertHasErrors(['role: Protected roles cannot be deleted.'])
            ->assertDontSee('confirmation_token');
    });

    it('still refuses a role someone got after the summary', function () {
        $admin = userWithPermissions([SystemPermission::ManageRolesResource->value]);
        $role = Role::factory()->create();
        $token = confirmationTokenFrom(AppServer::actingAs($admin)->tool(DeleteRoleTool::class, ['role_id' => $role->id]));
        User::factory()->create()->assignRole($role);

        AppServer::actingAs($admin)->tool(DeleteRoleTool::class, ['role_id' => $role->id, 'confirmation_token' => $token])
            ->assertHasErrors(['role: Remove this role from all users before deleting it.']);

        expect($role->fresh())->not->toBeNull();
    });
});

describe('sync_role_permissions', function () {
    it('refuses signed-in users without permission assignment access', function () {
        $role = Role::factory()->create();

        AppServer::actingAs(User::factory()->create())->tool(SyncRolePermissionsTool::class, [
            'role_id' => $role->id,
            'permission_ids' => [],
        ])->assertHasErrors(['This action is unauthorized.']);
    });

    it('confirms first and then syncs permissions onto a role', function () {
        $admin = userWithPermissions([SystemPermission::AssignPermissions->value]);
        $role = Role::factory()->create(['name' => 'editor']);
        $perm = Permission::factory()->create(['name' => 'edit articles']);

        $arguments = ['role_id' => $role->id, 'permission_ids' => [$perm->id]];
        $first = AppServer::actingAs($admin)->tool(SyncRolePermissionsTool::class, $arguments)
            ->assertOk()
            ->assertStructuredContentFragment(['confirmed' => false]);

        expect($role->fresh()->hasPermissionTo('edit articles'))->toBeFalse();

        $token = confirmationTokenFrom($first);

        AppServer::actingAs($admin)->tool(SyncRolePermissionsTool::class, [...$arguments, 'confirmation_token' => $token])
            ->assertOk()
            ->assertStructuredContentFragment([
                'confirmed' => true,
                'role_id' => $role->id,
                'role_name' => 'editor',
            ]);

        expect($role->fresh()->hasPermissionTo('edit articles'))->toBeTrue();
    });

    it('names what it adds and removes before asking for approval', function () {
        $admin = userWithPermissions([SystemPermission::AssignPermissions->value]);
        $role = Role::factory()->create(['name' => 'editor']);
        $role->givePermissionTo(Permission::factory()->create(['name' => 'view articles']));
        $role->givePermissionTo(Permission::factory()->create(['name' => 'edit articles']));
        $publish = Permission::factory()->create(['name' => 'publish articles']);
        $edit = Permission::query()->where('name', 'edit articles')->firstOrFail();

        AppServer::actingAs($admin)->tool(SyncRolePermissionsTool::class, ['role_id' => $role->id, 'permission_ids' => [$edit->id, $publish->id]])
            ->assertOk()
            ->assertStructuredContentPath('summary', 'Change the permissions of role "editor". Adds: publish articles. Removes: view articles.');
    });

    it('says a protected role keeps its protected permissions', function () {
        $admin = userWithPermissions([SystemPermission::AssignPermissions->value]);

        AppServer::actingAs($admin)->tool(SyncRolePermissionsTool::class, ['role_id' => protectedRole()->id, 'permission_ids' => []])
            ->assertOk()
            ->assertStructuredContentPath('summary', 'Change the permissions of role "super-admin". Nothing is added or removed. A protected role always keeps: assign permissions, assign roles, manage permissions resource, manage roles resource.');
    });
});

describe('get_role', function () {
    it('refuses signed-in users who may not assign permissions', function (array $permissions) {
        AppServer::actingAs(userWithPermissions($permissions))
            ->tool(GetRoleTool::class, ['role_id' => Role::factory()->create()->id])
            ->assertHasErrors(['This action is unauthorized.']);
    })->with([
        'no permissions' => [[]],
        'only manages roles' => [[SystemPermission::ManageRolesResource->value]],
    ]);

    it('says how to find a role that does not exist', function () {
        AppServer::actingAs(userWithPermissions([SystemPermission::AssignPermissions->value]))
            ->tool(GetRoleTool::class, ['role_id' => '00000000-0000-7000-8000-000000000000'])
            ->assertHasErrors(['No role with that id was found.']);
    });

    it('shows the role with its permissions and the assignable ones', function () {
        $admin = userWithPermissions([SystemPermission::AssignPermissions->value]);
        $held = Permission::factory()->create(['name' => 'edit articles']);
        $other = Permission::factory()->create(['name' => 'publish articles']);
        $role = Role::factory()->create(['name' => 'editor']);
        $role->givePermissionTo($held);

        AppServer::actingAs($admin)->tool(GetRoleTool::class, ['role_id' => $role->id])
            ->assertOk()
            ->assertExactStructuredContentStructure([
                'id', 'name', 'is_protected',
                'permissions' => ['*' => ['id', 'name']],
                'assignable_permissions' => ['*' => ['id', 'name', 'is_protected']],
            ])
            ->assertStructuredContentPath('permissions', [['id' => $held->id, 'name' => 'edit articles']])
            ->assertStructuredContentFragment(['id' => $other->id, 'name' => 'publish articles']);
    });
});

describe('update_role', function () {
    beforeEach(function () {
        $this->admin = userWithPermissions([SystemPermission::ManageRolesResource->value]);
        $this->role = Role::factory()->create(['name' => 'editor']);
    });

    it('refuses signed-in users without role management access', function () {
        AppServer::actingAs(User::factory()->create())
            ->tool(UpdateRoleTool::class, ['role_id' => $this->role->id, 'name' => 'writer'])
            ->assertHasErrors(['This action is unauthorized.']);
    });

    it('refuses a name another role has', function () {
        Role::factory()->create(['name' => 'writer']);

        AppServer::actingAs($this->admin)->tool(UpdateRoleTool::class, ['role_id' => $this->role->id, 'name' => ' writer '])
            ->assertHasErrors(['A role with that name already exists; choose a different name.']);
    });

    it('confirms first and then renames the role', function () {
        $arguments = ['role_id' => $this->role->id, 'name' => 'writer'];
        $first = AppServer::actingAs($this->admin)->tool(UpdateRoleTool::class, $arguments)
            ->assertOk()
            ->assertStructuredContentPath('summary', 'Rename the role "editor" to "writer". Everyone who holds it sees the new name.');

        expect($this->role->fresh()->name)->toBe('editor');

        AppServer::actingAs($this->admin)->tool(UpdateRoleTool::class, [...$arguments, 'confirmation_token' => confirmationTokenFrom($first)])
            ->assertOk()
            ->assertStructuredContentFragment(['confirmed' => true, 'name' => 'writer']);

        expect($this->role->fresh()->name)->toBe('writer');
    });

    it('refuses to rename a protected role before asking for approval', function () {
        AppServer::actingAs($this->admin)->tool(UpdateRoleTool::class, ['role_id' => protectedRole()->id, 'name' => 'writer'])
            ->assertHasErrors(['name: '])
            ->assertDontSee('confirmation_token');

        expect(protectedRole()->name)->toBe('super-admin');
    });
});
