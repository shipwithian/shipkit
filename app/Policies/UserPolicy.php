<?php

namespace App\Policies;

use App\Enums\SystemPermission;
use App\Enums\UserPermission;
use App\Models\User;

class UserPolicy
{
    /**
     * The users page serves both people who add members and people who assign roles.
     */
    public function viewAny(User $user): bool
    {
        return $user->can(UserPermission::ManageUsersResource->value)
            || $user->can(SystemPermission::AssignRoles->value);
    }

    public function create(User $user): bool
    {
        return $user->can(UserPermission::ManageUsersResource->value);
    }

    public function view(User $user, User $model): bool
    {
        return $user->is($model);
    }

    public function update(User $user, User $model): bool
    {
        return $user->is($model);
    }

    public function delete(User $user, User $model): bool
    {
        return $user->is($model) && ! $model->is_protected;
    }
}
