<?php

use App\Enums\SystemPermission;
use App\Enums\UserPermission;
use App\Mcp\Servers\AppServer;
use App\Mcp\Servers\PublicServer;
use App\Mcp\Tools\AccessControl\AddMemberTool;
use App\Mcp\Tools\AccessControl\ListAssignableRolesTool;
use App\Mcp\Tools\AccessControl\ListUsersTool;
use App\Mcp\Tools\AccessControl\SyncUserRolesTool;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Notifications\MemberAddedNotification;
use Illuminate\Support\Facades\Notification;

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
            ->assertHasErrors(['Send role_id as the id of a role from list_assignable_roles.']);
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

        AppServer::actingAs($actor)->tool(SyncUserRolesTool::class, ['user_id' => $target->id, 'role_ids' => [$privilegedRole->id]])
            ->assertHasErrors(['roles: You can only assign or remove roles whose permissions you hold.'])
            ->assertDontSee('confirmation_token');
    });

    it('still refuses a role that grew beyond the actor after the summary', function () {
        $actor = userWithPermissions([SystemPermission::AssignRoles->value]);
        $role = Role::factory()->create();
        $target = User::factory()->create();
        $arguments = ['user_id' => $target->id, 'role_ids' => [$role->id]];
        $token = confirmationTokenFrom(AppServer::actingAs($actor)->tool(SyncUserRolesTool::class, $arguments));
        $role->givePermissionTo(Permission::factory()->create(['name' => 'secret power']));

        AppServer::actingAs($actor)->tool(SyncUserRolesTool::class, [...$arguments, 'confirmation_token' => $token])
            ->assertHasErrors(['roles: You can only assign or remove roles whose permissions you hold.']);

        expect($target->roles()->count())->toBe(0);
    });

    it('names the roles it adds and removes before asking for approval', function () {
        $actor = userWithPermissions([SystemPermission::AssignRoles->value]);
        $kept = Role::factory()->create(['name' => 'barista']);
        $added = Role::factory()->create(['name' => 'shift lead']);
        $removed = Role::factory()->create(['name' => 'trainee']);
        $target = User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);
        $target->assignRole($kept, $removed);

        AppServer::actingAs($actor)->tool(SyncUserRolesTool::class, ['user_id' => $target->id, 'role_ids' => [$added->id, $kept->id]])
            ->assertOk()
            ->assertStructuredContentPath('summary', 'Set the roles of Ada Lovelace (ada@example.com) to: barista, shift lead. Adds: shift lead. Removes: trainee.');

        AppServer::actingAs($actor)->tool(SyncUserRolesTool::class, ['user_id' => $target->id, 'role_ids' => []])
            ->assertOk()
            ->assertStructuredContentPath('summary', 'Remove every role from Ada Lovelace (ada@example.com). Removes: barista, trainee.');
    });

    it('refuses to take the role from the last super admin before asking for approval', function () {
        $actor = userWithPermissions([SystemPermission::AssignRoles->value, SystemPermission::AssignPermissions->value]);

        AppServer::actingAs($actor)->tool(SyncUserRolesTool::class, ['user_id' => protectedUser()->id, 'role_ids' => []])
            ->assertHasErrors()
            ->assertDontSee('confirmation_token');
    });
});

describe('list_assignable_roles', function () {
    it('refuses signed-in users the users page would refuse', function () {
        AppServer::actingAs(userWithPermissions([SystemPermission::ManageRolesResource->value]))
            ->tool(ListAssignableRolesTool::class)
            ->assertHasErrors(['This action is unauthorized.']);
    });

    it('lists every role by name to whoever may open the users page', function (string $permission) {
        $role = Role::factory()->create(['name' => 'qa-lead']);

        AppServer::actingAs(userWithPermissions([$permission]))->tool(ListAssignableRolesTool::class)
            ->assertOk()
            ->assertExactStructuredContentStructure(['roles' => ['*' => ['id', 'name']]])
            ->assertStructuredContentFragment(['id' => $role->id, 'name' => 'qa-lead']);
    })->with([
        'manages users' => [UserPermission::ManageUsersResource->value],
        'assigns roles' => [SystemPermission::AssignRoles->value],
    ]);
});

describe('add_member', function () {
    beforeEach(function () {
        Notification::fake();
        $this->admin = userWithPermissions([UserPermission::ManageUsersResource->value]);
        $this->role = Role::factory()->create(['name' => 'editor']);
        $this->arguments = ['name' => 'Ana Cruz', 'email' => 'ana@example.com', 'role_id' => $this->role->id];
    });

    it('refuses signed-in users who do not manage users', function () {
        AppServer::actingAs(userWithPermissions([SystemPermission::AssignRoles->value]))
            ->tool(AddMemberTool::class, $this->arguments)
            ->assertHasErrors(['This action is unauthorized.']);

        expect(User::query()->where('email', 'ana@example.com')->exists())->toBeFalse();
        Notification::assertNothingSent();
    });

    it('refuses an email that is taken, whatever its case', function () {
        User::factory()->create(['email' => 'ana@example.com']);

        AppServer::actingAs($this->admin)->tool(AddMemberTool::class, [...$this->arguments, 'email' => 'Ana@Example.com'])
            ->assertHasErrors(['Someone with this email already has an account']);
    });

    it('confirms first, then adds the member and emails them once', function () {
        $arguments = [...$this->arguments, 'name' => ' Ana Cruz ', 'email' => 'Ana@Example.com'];
        $first = AppServer::actingAs($this->admin)->tool(AddMemberTool::class, $arguments)
            ->assertOk()
            ->assertStructuredContentPath('summary', 'Add Ana Cruz (ana@example.com) as a member with the role "editor", and email them a link to set their password.');

        expect(User::query()->where('email', 'ana@example.com')->exists())->toBeFalse();
        Notification::assertNothingSent();

        $confirmed = [...$arguments, 'confirmation_token' => confirmationTokenFrom($first)];

        // The repeat finds the email taken, by the account the first call made.
        foreach (range(1, 2) as $call) {
            AppServer::actingAs($this->admin)->tool(AddMemberTool::class, $confirmed)
                ->assertOk()
                ->assertStructuredContentFragment(['confirmed' => true, 'email' => 'ana@example.com', 'role_name' => 'editor']);
        }

        $member = User::query()->where('email', 'ana@example.com')->sole();

        expect($member->roles->modelKeys())->toBe([$this->role->id]);
        Notification::assertSentToTimes($member, MemberAddedNotification::class, 1);
    });

    it('refuses a role beyond the user before asking for approval', function () {
        $this->role->givePermissionTo(Permission::findOrCreate('publish posts', 'web'));

        AppServer::actingAs($this->admin)->tool(AddMemberTool::class, $this->arguments)
            ->assertHasErrors(['roles: You can only assign or remove roles whose permissions you hold.'])
            ->assertDontSee('confirmation_token');

        Notification::assertNothingSent();
    });

    it('leaves no account behind when the role grows beyond the user after the summary', function () {
        $token = confirmationTokenFrom(AppServer::actingAs($this->admin)->tool(AddMemberTool::class, $this->arguments));
        $this->role->givePermissionTo(Permission::findOrCreate('publish posts', 'web'));

        AppServer::actingAs($this->admin)->tool(AddMemberTool::class, [...$this->arguments, 'confirmation_token' => $token])
            ->assertHasErrors(['roles: You can only assign or remove roles whose permissions you hold.']);

        expect(User::query()->where('email', 'ana@example.com')->exists())->toBeFalse();
        Notification::assertNothingSent();
    });
});
