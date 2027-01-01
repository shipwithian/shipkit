<?php

namespace App\Models;

use App\Concerns\GuardsInvariants;
use App\Enums\SystemPermission;
use App\Enums\SystemRole;
use App\Exceptions\LastSuperAdminCannotBeRemoved;
use App\Exceptions\ProtectedRoleCannotBeDeleted;
use App\Exceptions\ProtectedRoleCannotBeRenamed;
use App\Exceptions\ProtectionMarkerCannotBeChanged;
use App\Exceptions\RoleExceedsActorPermissions;
use App\Exceptions\RoleIsInUse;
use Database\Factories\RoleFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * @property string $id
 * @property bool $is_protected
 * @property int $permissions_count
 * @property int $users_count
 */
class Role extends SpatieRole
{
    /** @use HasFactory<RoleFactory> */
    use GuardsInvariants, HasFactory, HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_protected' => 'boolean',
        ];
    }

    /**
     * The role's permissions, attached through {@see RolePermission} so removals are guarded.
     *
     * @return BelongsToMany<Model, Model, RolePermission, 'pivot'>
     */
    public function permissions(): BelongsToMany
    {
        return parent::permissions()->using(RolePermission::class);
    }

    /**
     * The users holding this role, attached through {@see RoleAssignment} so removals are guarded.
     *
     * @return BelongsToMany<Model, Model, RoleAssignment, 'pivot'>
     */
    public function users(): BelongsToMany
    {
        return parent::users()->using(RoleAssignment::class);
    }

    /**
     * The permissions the role holds once these are synced onto it: a protected role always keeps
     * the protected ones.
     *
     * @param  array<int, string>  $permissionIds
     * @return list<string>
     */
    public function permissionIdsAfterSyncing(array $permissionIds): array
    {
        if ($this->is_protected) {
            $permissionIds = [
                ...$permissionIds,
                ...Permission::query()->where('is_protected', true)->pluck('id')->all(),
            ];
        }

        return array_values(array_unique(array_map(strtolower(...), $permissionIds)));
    }

    /**
     * @throws ProtectedRoleCannotBeRenamed
     */
    public function ensureCanBeRenamedTo(string $name): void
    {
        if ($this->getOriginal('is_protected') && $this->getOriginal('name') !== $name) {
            throw new ProtectedRoleCannotBeRenamed;
        }
    }

    /**
     * @throws ProtectedRoleCannotBeDeleted
     * @throws RoleIsInUse
     */
    public function ensureCanBeDeleted(): void
    {
        if ($this->getOriginal('is_protected')) {
            throw new ProtectedRoleCannotBeDeleted;
        }

        if ($this->users()->exists()) {
            throw new RoleIsInUse;
        }
    }

    /**
     * @throws ProtectionMarkerCannotBeChanged
     */
    public function ensureProtectionIsUnchanged(): void
    {
        if ($this->isDirty('is_protected')) {
            throw new ProtectionMarkerCannotBeChanged;
        }
    }

    protected function guardUpdate(): void
    {
        $this->ensureProtectionIsUnchanged();
        $this->ensureCanBeRenamedTo($this->name);
    }

    protected function guardDelete(): void
    {
        $this->ensureCanBeDeleted();
    }

    /**
     * Refuse to take this role from its only holder when it is the super-admin role.
     *
     * The holders are locked so two concurrent removals cannot both see another holder remaining;
     * the lock holds because {@see GuardsInvariants} runs the guard and the delete in one transaction.
     *
     * @throws LastSuperAdminCannotBeRemoved
     */
    public function ensureCanLoseHolder(string $holderId): void
    {
        if ($this->getOriginal('name') !== SystemRole::SuperAdmin->value) {
            return;
        }

        $holders = $this->users()->lockForUpdate()->limit(2)->get();

        if ($holders->count() === 1 && $holders->first()?->getKey() === $holderId) {
            throw new LastSuperAdminCannotBeRemoved;
        }
    }

    /**
     * Whether the actor holds every permission of this role, so giving it to someone grants nothing
     * the actor lacks. An actor who holds `assign permissions` is exempt: they can already put any
     * permission on their own role, so the check would only add steps, not stop them. Load the
     * role's permissions first.
     */
    public function isAssignableBy(User $actor): bool
    {
        $actorPermissions = $actor->getAllPermissions();

        return $actorPermissions->contains('name', SystemPermission::AssignPermissions->value)
            || $this->permissions->pluck('id')->diff($actorPermissions->pluck('id'))->isEmpty();
    }

    /**
     * Refuse to let the actor give or take this role when it holds a permission they lack. Load the
     * role's permissions first.
     *
     * @throws RoleExceedsActorPermissions
     */
    public function ensureCanBeAssignedBy(User $actor): void
    {
        if (! $this->isAssignableBy($actor)) {
            throw new RoleExceedsActorPermissions;
        }
    }

    /**
     * Refuse to let the actor give or take any of these roles when one holds a permission they lack.
     *
     * @param  array<int, string>  $roleIds
     *
     * @throws RoleExceedsActorPermissions
     */
    public static function ensureAssignableBy(User $actor, array $roleIds): void
    {
        self::query()
            ->whereKey($roleIds)
            ->with('permissions:id')
            ->get()
            ->each(fn (self $role) => $role->ensureCanBeAssignedBy($actor));
    }
}
