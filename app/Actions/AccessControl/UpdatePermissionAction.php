<?php

namespace App\Actions\AccessControl;

use App\Exceptions\ProtectedPermissionCannotBeRenamed;
use App\Models\Permission;

class UpdatePermissionAction
{
    /**
     * @throws ProtectedPermissionCannotBeRenamed
     */
    public function handle(Permission $permission, string $name): Permission
    {
        $permission->update(['name' => $name]);

        return $permission;
    }
}
