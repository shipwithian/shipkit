<?php

namespace Database\Seeders;

use App\Enums\SystemRole;
use App\Enums\UserPermission;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

class UserPermissionSeeder extends Seeder
{
    /**
     * Create the permissions for managing users and grant each to the super admin, only when it was
     * just created, so running this again keeps what an admin has since changed.
     *
     * The registrar is flushed by hand because `DatabaseSeeder` silences the model events that
     * would flush it.
     */
    public function run(PermissionRegistrar $registrar): void
    {
        $registrar->forgetCachedPermissions();

        DB::transaction(function (): void {
            $superAdmin = Role::query()->where('name', SystemRole::SuperAdmin->value)->where('guard_name', 'web')->firstOrFail();

            foreach (UserPermission::cases() as $case) {
                $permission = Permission::query()->firstOrCreate(['name' => $case->value, 'guard_name' => 'web']);

                if ($permission->wasRecentlyCreated) {
                    $superAdmin->givePermissionTo($permission);
                }
            }
        });

        $registrar->forgetCachedPermissions();
    }
}
