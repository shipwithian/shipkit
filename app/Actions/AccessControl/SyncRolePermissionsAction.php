<?php

namespace App\Actions\AccessControl;

use App\Models\Permission;
use App\Models\Role;
use App\Support\Channel;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

class SyncRolePermissionsAction
{
    /**
     * @param  array<int, string>  $permissionIds
     */
    public function handle(Role $role, array $permissionIds, Channel $channel): void
    {
        if ($role->is_protected) {
            $permissionIds = [
                ...$permissionIds,
                ...Permission::query()->where('is_protected', true)->pluck('id')->all(),
            ];
        }

        $permissionIds = array_values(array_unique(array_map(strtolower(...), $permissionIds)));

        DB::transaction(function () use ($role, $permissionIds): void {
            $role->permissions()->sync($permissionIds);

            $role->unsetRelation('permissions');
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });

        $channel->logInfo('Role permissions synced', [
            'role_id' => $role->id,
            'permission_ids' => $permissionIds,
        ]);
    }
}
