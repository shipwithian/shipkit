<?php

use App\Enums\SystemRole;
use App\Models\Role;
use Database\Seeders\UserPermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

return new class extends Migration
{
    /**
     * Create the permission to manage users in a database that is already set up, such as
     * production, which runs migrations on every deploy but never the seeders. A database without
     * the super admin role is not set up yet and gets the permission when it is seeded.
     */
    public function up(): void
    {
        if (! Role::query()->where('name', SystemRole::SuperAdmin->value)->where('guard_name', 'web')->exists()) {
            return;
        }

        Artisan::call('db:seed', ['--class' => UserPermissionSeeder::class, '--force' => true]);
    }

    /**
     * Leave the permission in place: an admin may have granted it to other roles since.
     */
    public function down(): void {}
};
