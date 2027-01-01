<?php

use App\Enums\SystemPermission;
use App\Enums\UserPermission;
use App\Mcp\Servers\AppServer;
use App\Mcp\Tools\AccessControl\CreateInviteLinkTool;
use App\Mcp\Tools\AccessControl\ListInviteLinksTool;
use App\Mcp\Tools\AccessControl\RevokeInviteLinkTool;
use App\Models\InviteLink;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;

describe('list_invite_links', function () {
    it('refuses signed-in users without user management access', function () {
        AppServer::actingAs(User::factory()->create())->tool(ListInviteLinksTool::class)
            ->assertHasErrors(['This action is unauthorized.']);
    });

    it('lists invite links without exposing secret tokens or signup URLs', function () {
        $admin = userWithPermissions([UserPermission::ManageUsersResource->value]);
        $role = Role::factory()->create(['name' => 'contributor']);
        $link = InviteLink::factory()->for($role)->for($admin, 'creator')->create(['label' => 'Batch 1']);

        AppServer::actingAs($admin)->tool(ListInviteLinksTool::class)
            ->assertOk()
            ->assertExactStructuredContentStructure([
                'invite_links' => ['*' => ['id', 'label', 'role_id', 'role_name', 'creator_name', 'status', 'uses_count', 'max_uses', 'expires_at', 'revoked_at', 'created_at']],
            ])
            ->assertStructuredContentFragment([
                'id' => $link->id,
                'label' => 'Batch 1',
                'role_name' => 'contributor',
                'status' => 'active',
            ])
            ->assertDontSee($link->token)
            ->assertDontSee($link->url());
    });
});

describe('create_invite_link', function () {
    it('refuses signed-in users without user management access', function () {
        $role = Role::factory()->create();

        AppServer::actingAs(User::factory()->create())->tool(CreateInviteLinkTool::class, ['role_id' => $role->id])
            ->assertHasErrors(['This action is unauthorized.']);
    });

    it('refuses a role that holds a permission the user lacks', function () {
        $admin = userWithPermissions([UserPermission::ManageUsersResource->value]);
        $role = Role::factory()->create();
        $role->givePermissionTo(Permission::findOrCreate('publish posts', 'web'));

        AppServer::actingAs($admin)->tool(CreateInviteLinkTool::class, ['role_id' => $role->id])
            ->assertHasErrors(['roles: You can only assign or remove roles whose permissions you hold.'])
            ->assertDontSee('confirmation_token');

        expect(InviteLink::query()->count())->toBe(0);
    });

    it('still refuses a role that grew beyond the user after the summary', function () {
        $admin = userWithPermissions([UserPermission::ManageUsersResource->value]);
        $role = Role::factory()->create();
        $token = confirmationTokenFrom(AppServer::actingAs($admin)->tool(CreateInviteLinkTool::class, ['role_id' => $role->id]));
        $role->givePermissionTo(Permission::findOrCreate('publish posts', 'web'));

        AppServer::actingAs($admin)->tool(CreateInviteLinkTool::class, ['role_id' => $role->id, 'confirmation_token' => $token])
            ->assertHasErrors(['roles: You can only assign or remove roles whose permissions you hold.']);

        expect(InviteLink::query()->count())->toBe(0);
    });

    it('confirms first and then creates an invite link returning its signup URL', function () {
        $admin = userWithPermissions([UserPermission::ManageUsersResource->value, SystemPermission::AssignPermissions->value]);
        $role = Role::factory()->create(['name' => 'new-dev']);

        $arguments = ['role_id' => $role->id, 'label' => 'Spring intake', 'expires_in_days' => 7, 'max_uses' => 5];
        $first = AppServer::actingAs($admin)->tool(CreateInviteLinkTool::class, $arguments)
            ->assertOk()
            ->assertStructuredContentFragment(['confirmed' => false]);

        expect(InviteLink::query()->count())->toBe(0);

        $token = confirmationTokenFrom($first);

        AppServer::actingAs($admin)->tool(CreateInviteLinkTool::class, [...$arguments, 'confirmation_token' => $token])
            ->assertOk()
            ->assertStructuredContentFragment([
                'confirmed' => true,
                'label' => 'Spring intake',
                'role_name' => 'new-dev',
                'status' => 'active',
                'max_uses' => 5,
            ]);

        $link = InviteLink::query()->firstOrFail();
        expect($link->label)->toBe('Spring intake')
            ->and($link->max_uses)->toBe(5);
    });
});

describe('revoke_invite_link', function () {
    it('refuses signed-in users without user management access', function () {
        $link = InviteLink::factory()->create();

        AppServer::actingAs(User::factory()->create())->tool(RevokeInviteLinkTool::class, ['invite_link_id' => $link->id])
            ->assertHasErrors(['This action is unauthorized.']);
    });

    it('confirms first, revokes the invite link, and reports if already revoked', function () {
        $admin = userWithPermissions([UserPermission::ManageUsersResource->value]);
        $link = InviteLink::factory()->create();

        $first = AppServer::actingAs($admin)->tool(RevokeInviteLinkTool::class, ['invite_link_id' => $link->id])
            ->assertOk()
            ->assertStructuredContentFragment(['confirmed' => false]);

        expect($link->fresh()->isRevoked())->toBeFalse();

        $token = confirmationTokenFrom($first);

        AppServer::actingAs($admin)->tool(RevokeInviteLinkTool::class, [
            'invite_link_id' => $link->id,
            'confirmation_token' => $token,
        ])
            ->assertOk()
            ->assertStructuredContentFragment([
                'confirmed' => true,
                'id' => $link->id,
                'status' => 'revoked',
            ]);

        expect($link->fresh()->isRevoked())->toBeTrue();

        AppServer::actingAs($admin)->tool(RevokeInviteLinkTool::class, ['invite_link_id' => $link->id])
            ->assertHasErrors(['invite: This invite link has already been revoked.'])
            ->assertDontSee('confirmation_token');
    });

    it('still refuses a link someone revoked after the summary', function () {
        $admin = userWithPermissions([UserPermission::ManageUsersResource->value]);
        $link = InviteLink::factory()->create();
        $token = confirmationTokenFrom(AppServer::actingAs($admin)->tool(RevokeInviteLinkTool::class, ['invite_link_id' => $link->id]));
        $link->revoked_at = now();
        $link->save();

        AppServer::actingAs($admin)->tool(RevokeInviteLinkTool::class, ['invite_link_id' => $link->id, 'confirmation_token' => $token])
            ->assertHasErrors(['invite: This invite link has already been revoked.']);
    });
});
