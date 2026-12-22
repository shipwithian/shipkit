<?php

namespace App\Models;

use App\Concerns\GuardsInvariants;
use App\Exceptions\PermissionIsInUse;
use App\Exceptions\ProtectedPermissionCannotBeDeleted;
use App\Exceptions\ProtectedPermissionCannotBeRenamed;
use App\Exceptions\ProtectionMarkerCannotBeChanged;
use Database\Factories\PermissionFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Permission\Models\Permission as SpatiePermission;

/**
 * @property string $id
 * @property bool $is_protected
 * @property int $roles_count
 * @property int $users_count
 */
class Permission extends SpatiePermission
{
    /** @use HasFactory<PermissionFactory> */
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
     * The roles holding this permission, attached through {@see RolePermission} so removals are guarded.
     *
     * @return BelongsToMany<Model, Model, RolePermission, 'pivot'>
     */
    public function roles(): BelongsToMany
    {
        return parent::roles()->using(RolePermission::class);
    }

    /**
     * @throws ProtectedPermissionCannotBeRenamed
     */
    public function ensureCanBeRenamedTo(string $name): void
    {
        if ($this->getOriginal('is_protected') && $this->getOriginal('name') !== $name) {
            throw new ProtectedPermissionCannotBeRenamed;
        }
    }

    /**
     * @throws ProtectedPermissionCannotBeDeleted
     * @throws PermissionIsInUse
     */
    public function ensureCanBeDeleted(): void
    {
        if ($this->getOriginal('is_protected')) {
            throw new ProtectedPermissionCannotBeDeleted;
        }

        if ($this->roles()->exists() || $this->users()->exists()) {
            throw new PermissionIsInUse;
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
}
