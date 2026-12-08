<?php

namespace App\Actions\AccessControl;

use App\Exceptions\ProtectedRoleCannotBeRenamed;
use App\Models\Role;

class UpdateRoleAction
{
    /**
     * @throws ProtectedRoleCannotBeRenamed
     */
    public function handle(Role $role, string $name): Role
    {
        $role->update(['name' => $name]);

        return $role;
    }
}
