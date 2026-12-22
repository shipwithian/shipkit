<?php

use App\Enums\SystemPermission;
use App\Enums\UserPermission;
use App\Models\InviteLink;
use App\Models\Permission;
use App\Models\User;

beforeEach(function () {
    Permission::findOrCreate(UserPermission::ManageUsersResource->value, 'web');
    Permission::findOrCreate(SystemPermission::AssignRoles->value, 'web');
});

it('allows users with manage users resource to view, create, and revoke invite links', function () {
    $admin = User::factory()->create();
    $admin->givePermissionTo(UserPermission::ManageUsersResource->value);
    $inviteLink = InviteLink::factory()->create();

    expect($admin->can('viewAny', InviteLink::class))->toBeTrue();
    expect($admin->can('create', InviteLink::class))->toBeTrue();
    expect($admin->can('delete', $inviteLink))->toBeTrue();
});

it('denies users without manage users resource, even if they can assign roles', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(SystemPermission::AssignRoles->value);
    $inviteLink = InviteLink::factory()->create();

    expect($user->can('viewAny', InviteLink::class))->toBeFalse();
    expect($user->can('create', InviteLink::class))->toBeFalse();
    expect($user->can('delete', $inviteLink))->toBeFalse();
});
