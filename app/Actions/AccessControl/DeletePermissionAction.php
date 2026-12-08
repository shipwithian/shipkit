<?php

namespace App\Actions\AccessControl;

use App\Exceptions\PermissionIsInUse;
use App\Exceptions\ProtectedPermissionCannotBeDeleted;
use App\Models\Permission;

class DeletePermissionAction
{
    /**
     * @throws ProtectedPermissionCannotBeDeleted
     * @throws PermissionIsInUse
     */
    public function handle(Permission $permission): void
    {
        $permission->delete();
    }
}
