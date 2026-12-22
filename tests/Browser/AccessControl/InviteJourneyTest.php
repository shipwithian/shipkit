<?php

use App\Models\InviteLink;
use App\Models\Role;
use App\Models\User;
use App\Notifications\MemberAddedNotification;
use Illuminate\Support\Facades\Notification;

/*
 * The dialogs send a role and a lifetime through select primitives, which only a browser fills in.
 */

it('adds a member with the role chosen in the dialog', function () {
    Notification::fake();
    Role::factory()->create(['name' => 'editor']);
    $this->actingAs(userWithPermissions(['manage users resource']));

    visit(route('users.index'))
        ->click('role=button[name="Add member"]')
        ->fill('#member-name', 'Ana Cruz')
        ->fill('#member-email', 'ana@example.com')
        ->click('#member-role')
        ->click('role=option[name="editor"]')
        ->click('role=dialog >> role=button[name="Add member"]')
        ->assertSee('We emailed them a link')
        ->assertSee('ana@example.com');

    $member = User::query()->where('email', 'ana@example.com')->sole();

    expect($member->hasRole('editor'))->toBeTrue();
    Notification::assertSentTo($member, MemberAddedNotification::class);
});

it('creates a link that never expires, then revokes it', function () {
    Role::factory()->create(['name' => 'editor']);
    $this->actingAs(userWithPermissions(['manage users resource']));

    $page = visit(route('users.index'))
        ->click('role=button[name="Create invite link"]')
        ->click('#invite-role')
        ->click('role=option[name="editor"]')
        ->fill('#invite-label', 'Kitchen')
        ->click('#invite-expires')
        ->click('role=option[name="Never expires"]')
        ->click('role=button[name="Create link"]')
        ->assertPresent('role=button[name="Copy Kitchen link"]');

    expect(InviteLink::query()->sole())->expires_at->toBeNull()->label->toBe('Kitchen');

    $page->click('role=button[name="Revoke Kitchen link"]')
        ->click('role=button[name="Revoke link"]')
        ->assertMissing('role=button[name="Copy Kitchen link"]')
        ->assertSee('Revoked');

    expect(InviteLink::query()->sole()->isRevoked())->toBeTrue();
});

it('lets someone sign up from an invite', function () {
    Notification::fake();
    $inviteLink = InviteLink::factory()->create();

    visit($inviteLink->url())
        ->fill('name', 'Ana Cruz')
        ->fill('email', 'ana@example.com')
        ->fill('password', 'a-long-Passw0rd!')
        ->fill('password_confirmation', 'a-long-Passw0rd!')
        ->click('role=button[name="Create account"]')
        ->assertPathIs('/email/verify');

    expect(User::query()->where('email', 'ana@example.com')->sole()->roles->modelKeys())->toBe([$inviteLink->role_id]);
});
