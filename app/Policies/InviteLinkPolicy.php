<?php

namespace App\Policies;

use App\Enums\UserPermission;
use App\Models\InviteLink;
use App\Models\User;

class InviteLinkPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(UserPermission::ManageUsersResource->value);
    }

    public function create(User $user): bool
    {
        return $user->can(UserPermission::ManageUsersResource->value);
    }

    /**
     * Seeing the address of a link is as good as holding its role: anyone can open it and sign up.
     * So it is shown only to someone who could give that role themselves.
     */
    public function viewUrl(User $user, InviteLink $inviteLink): bool
    {
        return $user->can(UserPermission::ManageUsersResource->value)
            && $inviteLink->role?->isAssignableBy($user) === true;
    }

    public function delete(User $user, InviteLink $inviteLink): bool
    {
        return $user->can(UserPermission::ManageUsersResource->value);
    }
}
