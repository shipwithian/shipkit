<?php

namespace App\Queries\AccessControl;

use App\Models\User;

class UserFindQuery
{
    /**
     * Find one user by id with their roles loaded, or null when not found.
     */
    public function handle(string $userId): ?User
    {
        return User::query()
            ->with('roles:id,name')
            ->find($userId);
    }
}
