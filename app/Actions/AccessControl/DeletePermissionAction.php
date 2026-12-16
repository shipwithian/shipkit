<?php

namespace App\Actions\AccessControl;

use App\Exceptions\PermissionIsInUse;
use App\Exceptions\ProtectedPermissionCannotBeDeleted;
use App\Models\Permission;
use App\Support\Channel;

class DeletePermissionAction
{
    /**
     * @throws ProtectedPermissionCannotBeDeleted
     * @throws PermissionIsInUse
     */
    public function handle(Permission $permission, Channel $channel): void
    {
        $permission->delete();

        $channel->logInfo('Permission deleted', [
            'permission_id' => $permission->id,
            'permission_name' => $permission->name,
        ]);
    }
}
