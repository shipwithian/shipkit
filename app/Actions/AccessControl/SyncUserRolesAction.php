<?php

namespace App\Actions\AccessControl;

use App\Enums\SystemPermission;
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
     * An actor who holds `assign permissions` is exempt: they can already put any permission on their
     * own role, so the check would only add steps, not stop them.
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

        $this->ensureActorHoldsPermissionsOf($actor, $changedRoleIds);

        DB::transaction(function () use ($user, $roleIds): void {
            $user->roles()->sync($roleIds);

            $user->unsetRelation('roles');
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });

        $channel->logInfo('User roles synced', [
            'actor_id' => $actor->id,
            'user_id' => $user->id,
            'role_ids' => $roleIds,
        ]);
    }

    /**
     * @param  array<int, string>  $roleIds
     *
     * @throws RoleExceedsActorPermissions
     */
    private function ensureActorHoldsPermissionsOf(User $actor, array $roleIds): void
    {
        if ($roleIds === []) {
            return;
        }

        $actorPermissions = $actor->getAllPermissions();

        if ($actorPermissions->contains('name', SystemPermission::AssignPermissions->value)) {
            return;
        }

        $actorPermissionIds = $actorPermissions->pluck('id');

        $exceedsActor = Role::query()
            ->whereKey($roleIds)
            ->with('permissions:id')
            ->get()
            ->contains(fn (Role $role): bool => $role->permissions->pluck('id')->diff($actorPermissionIds)->isNotEmpty());

        if ($exceedsActor) {
            throw new RoleExceedsActorPermissions;
        }
    }
}
