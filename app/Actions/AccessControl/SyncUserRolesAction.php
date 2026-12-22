<?php

namespace App\Actions\AccessControl;

use App\Exceptions\RoleExceedsActorPermissions;
use App\Models\Role;
use App\Models\User;
use App\Support\Channel;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

class SyncUserRolesAction
{
    /**
     * Give the user exactly these roles. The actor must hold every permission of each role they add
     * or remove, so nobody can grant themselves more access or strip it from someone who has more.
     * {@see Role::isAssignableBy()} says who is exempt.
     *
     * @param  array<int, string>  $roleIds
     *
     * @throws RoleExceedsActorPermissions
     */
    public function handle(User $actor, User $user, array $roleIds, Channel $channel): void
    {
        $roleIds = array_values(array_unique(array_map(strtolower(...), $roleIds)));
        $currentRoleIds = $user->roles()->pluck((new Role)->qualifyColumn('id'))->all();
        $changedRoleIds = [
            ...array_diff($roleIds, $currentRoleIds),
            ...array_diff($currentRoleIds, $roleIds),
        ];

        Role::ensureAssignableBy($actor, $changedRoleIds);

        DB::transaction(function () use ($user, $roleIds): void {
            $user->roles()->sync($roleIds);

            $user->unsetRelation('roles');
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });

        // `AddMemberAction` calls this inside its own transaction, which may still roll back.
        DB::afterCommit(fn () => $channel->logInfo('User roles synced', [
            'actor_id' => $actor->id,
            'user_id' => $user->id,
            'role_ids' => $roleIds,
        ]));
    }
}
