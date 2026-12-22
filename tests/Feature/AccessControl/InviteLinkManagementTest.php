<?php

use App\Actions\AccessControl\CreateInviteLinkAction;
use App\Actions\AccessControl\RevokeInviteLinkAction;
use App\Enums\SystemPermission;
use App\Enums\UserPermission;
use App\Exceptions\InviteLinkAlreadyRevoked;
use App\Exceptions\RoleExceedsActorPermissions;
use App\Models\InviteLink;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Policies\InviteLinkPolicy;
use App\Support\Channel;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Permission::findOrCreate(UserPermission::ManageUsersResource->value, 'web');
    Permission::findOrCreate(SystemPermission::AssignRoles->value, 'web');
    Permission::findOrCreate(SystemPermission::AssignPermissions->value, 'web');
});

describe('index', function () {
    it('shows invite links to users with manage users resource', function () {
        $admin = User::factory()->create();
        $admin->givePermissionTo(UserPermission::ManageUsersResource->value);

        $role = Role::create(['name' => 'team-member', 'guard_name' => 'web']);
        $active = InviteLink::factory()->create(['role_id' => $role->id, 'label' => 'Designers']);
        $revoked = InviteLink::factory()->revoked()->create(['role_id' => $role->id, 'label' => 'Old link']);

        $this->actingAs($admin)
            ->get(route('users.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('users/index')
                ->where('can.viewInvites', true)
                ->where('can.createInvites', true)
                ->has('inviteLinks', 2)
                ->where('inviteLinks.1.id', $revoked->id)
                ->where('inviteLinks.1.status', 'revoked')
                ->where('inviteLinks.1.url', null)
                ->where('inviteLinks.0.id', $active->id)
                ->where('inviteLinks.0.status', 'active')
                ->where('inviteLinks.0.url', $active->url())
            );
    });

    it('hides the address of a link whose role holds a permission the viewer lacks', function () {
        $publisher = Role::create(['name' => 'publisher', 'guard_name' => 'web']);
        $publisher->givePermissionTo(Permission::findOrCreate('publish posts', 'web'));
        $inviteLink = InviteLink::factory()->create(['role_id' => $publisher->id]);

        $this->actingAs(userWithPermissions([UserPermission::ManageUsersResource->value]))
            ->get(route('users.index'))
            ->assertDontSee($inviteLink->token)
            ->assertInertia(fn (Assert $page) => $page
                ->where('inviteLinks.0.id', $inviteLink->id)
                ->where('inviteLinks.0.url', null)
                ->where('inviteLinks.0.can', ['viewUrl' => false, 'revoke' => true])
            );

        $this->actingAs(userWithPermissions([UserPermission::ManageUsersResource->value, 'publish posts']))
            ->get(route('users.index'))
            ->assertInertia(fn (Assert $page) => $page->where('inviteLinks.0.url', $inviteLink->url()));
    });

    it('keeps a working link in the list however many dead ones are newer', function () {
        $working = InviteLink::factory()->create(['created_at' => now()->subYear()]);
        InviteLink::factory()->count(50)->revoked()->recycle($working->role)->recycle($working->creator)->create();

        $this->actingAs(userWithPermissions([UserPermission::ManageUsersResource->value]))
            ->get(route('users.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('inviteLinks', 50)
                ->where('inviteLinks.0.id', $working->id)
            );
    });

    it('takes viewing and creating invites from their own abilities', function () {
        $inviteLink = InviteLink::factory()->create();
        $this->partialMock(InviteLinkPolicy::class)->shouldReceive('create')->andReturnFalse();

        $this->actingAs(userWithPermissions([UserPermission::ManageUsersResource->value]))
            ->get(route('users.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('can.viewInvites', true)
                ->where('can.createInvites', false)
                ->where('inviteLinks.0.id', $inviteLink->id)
            );
    });

    it('hides invite links from users who only have assign roles', function () {
        $roleAssigner = User::factory()->create();
        $roleAssigner->givePermissionTo(SystemPermission::AssignRoles->value);

        InviteLink::factory()->create();

        $this->actingAs($roleAssigner)
            ->get(route('users.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('users/index')
                ->where('can.viewInvites', false)
                ->where('can.createInvites', false)
                ->has('inviteLinks', 0)
            );
    });
});

describe('store', function () {
    it('redirects guests to login', function () {
        $role = Role::create(['name' => 'team-member', 'guard_name' => 'web']);

        $this->post(route('invite-links.store'), ['role' => $role->id])
            ->assertRedirect(route('login'));

        $this->assertDatabaseCount('invite_links', 0);
    });

    it('forbids users without manage users resource', function () {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'team-member', 'guard_name' => 'web']);

        $this->actingAs($user)
            ->post(route('invite-links.store'), ['role' => $role->id])
            ->assertForbidden();

        $this->assertDatabaseCount('invite_links', 0);
    });

    it('validates role, label, expiry, and max uses', function () {
        $admin = User::factory()->create();
        $admin->givePermissionTo(UserPermission::ManageUsersResource->value);

        $this->actingAs($admin)
            ->post(route('invite-links.store'), [
                'role' => '00000000-0000-7000-8000-000000000000',
                'label' => str_repeat('a', 101),
                'expires_in_days' => 0,
                'max_uses' => 0,
            ])
            ->assertSessionHasErrors(['role', 'label', 'expires_in_days', 'max_uses']);
    });

    it('creates a reusable invite link with encrypted token and hash', function () {
        $admin = User::factory()->create();
        $admin->givePermissionTo(UserPermission::ManageUsersResource->value);
        $role = Role::create(['name' => 'team-member', 'guard_name' => 'web']);

        $this->actingAs($admin)
            ->post(route('invite-links.store'), [
                'role' => $role->id,
                'label' => 'Frontend hires',
                'expires_in_days' => 7,
                'max_uses' => 5,
            ])
            ->assertRedirect(route('users.index'));

        $inviteLink = InviteLink::query()->firstOrFail();

        expect($inviteLink->role_id)->toBe($role->id);
        expect($inviteLink->created_by)->toBe($admin->id);
        expect($inviteLink->label)->toBe('Frontend hires');
        expect($inviteLink->max_uses)->toBe(5);
        expect($inviteLink->uses_count)->toBe(0);
        expect($inviteLink->expires_at)->not->toBeNull();
        expect($inviteLink->token_hash)->toBe(InviteLink::hashToken($inviteLink->token));
    });

    it('creates an invite link with no expiry and unlimited uses', function () {
        $admin = User::factory()->create();
        $admin->givePermissionTo(UserPermission::ManageUsersResource->value);
        $role = Role::create(['name' => 'team-member', 'guard_name' => 'web']);

        $this->actingAs($admin)
            ->post(route('invite-links.store'), [
                'role' => $role->id,
                'label' => '',
                'expires_in_days' => '',
                'max_uses' => '',
            ])
            ->assertRedirect(route('users.index'));

        $inviteLink = InviteLink::query()->firstOrFail();

        expect($inviteLink->label)->toBeNull();
        expect($inviteLink->expires_at)->toBeNull();
        expect($inviteLink->max_uses)->toBeNull();
        expect($inviteLink->isActive())->toBeTrue();
    });

    it('refuses creating an invite link for a role whose permissions exceed the actor', function () {
        $admin = User::factory()->create();
        $admin->givePermissionTo(UserPermission::ManageUsersResource->value);

        $higherPermission = Permission::findOrCreate('delete everything', 'web');
        $higherRole = Role::create(['name' => 'super-operator', 'guard_name' => 'web']);
        $higherRole->givePermissionTo($higherPermission);

        $this->actingAs($admin)
            ->post(route('invite-links.store'), ['role' => $higherRole->id])
            ->assertSessionHasErrors('roles');

        $this->assertDatabaseCount('invite_links', 0);

        expect(fn () => app(CreateInviteLinkAction::class)->handle($admin, $higherRole->id, Channel::web()))
            ->toThrow(RoleExceedsActorPermissions::class);
    });
});

describe('destroy', function () {
    it('redirects guests to login', function () {
        $inviteLink = InviteLink::factory()->create();

        $this->delete(route('invite-links.destroy', $inviteLink))
            ->assertRedirect(route('login'));

        expect($inviteLink->fresh()->isRevoked())->toBeFalse();
    });

    it('forbids users without manage users resource', function () {
        $user = User::factory()->create();
        $inviteLink = InviteLink::factory()->create();

        $this->actingAs($user)
            ->delete(route('invite-links.destroy', $inviteLink))
            ->assertForbidden();

        expect($inviteLink->fresh()->isRevoked())->toBeFalse();
    });

    it('revokes an active invite link', function () {
        $admin = User::factory()->create();
        $admin->givePermissionTo(UserPermission::ManageUsersResource->value);
        $inviteLink = InviteLink::factory()->create();

        $this->actingAs($admin)
            ->from(route('users.index'))
            ->delete(route('invite-links.destroy', $inviteLink))
            ->assertRedirect(route('users.index'));

        expect($inviteLink->fresh()->isRevoked())->toBeTrue();
    });

    it('refuses revoking an already-revoked link or clearing revoked_at', function () {
        $admin = User::factory()->create();
        $inviteLink = InviteLink::factory()->revoked()->create();

        expect(fn () => app(RevokeInviteLinkAction::class)->handle($admin, $inviteLink, Channel::web()))
            ->toThrow(InviteLinkAlreadyRevoked::class);

        $inviteLink->revoked_at = null;
        expect(fn () => $inviteLink->save())->toThrow(InviteLinkAlreadyRevoked::class);
    });
});
