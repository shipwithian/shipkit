<?php

namespace App\Models;

use App\Concerns\GuardsInvariants;
use App\Enums\SystemRole;
use App\Exceptions\LastSuperAdminCannotBeRemoved;
use App\Exceptions\ProtectedAccountCannotBeDeleted;
use App\Exceptions\ProtectionMarkerCannotBeChanged;
use App\Exceptions\RoleExceedsActorPermissions;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;
use SensitiveParameter;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property string $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property bool $is_protected
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, OAuthenticatable, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use GuardsInvariants, HasApiTokens, HasFactory, HasRoles {
        HasRoles::roles as spatieRoles;
    }

    use HasUuids, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * The guard roles and permissions are stored on. Spatie would otherwise take the request's
     * default guard, so an API or MCP request (the `api` guard) would see none of the user's
     * permissions.
     */
    public function guardName(): string
    {
        return 'web';
    }

    /**
     * The column defaults, so a user created in memory reports the same values as one read back.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_protected' => false,
    ];

    /**
     * The user's roles, attached through {@see RoleAssignment} so removals run the role guards.
     *
     * @return BelongsToMany<Model, Model, RoleAssignment, 'pivot'>
     */
    public function roles(): BelongsToMany
    {
        return $this->spatieRoles()->using(RoleAssignment::class);
    }

    /**
     * @param  string  $token
     */
    public function sendPasswordResetNotification(#[SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailNotification);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'is_protected' => 'boolean',
        ];
    }

    /**
     * Refuse to let the actor give the user exactly these roles when one they would add or remove
     * holds a permission the actor lacks.
     *
     * @param  array<int, string>  $roleIds
     *
     * @throws RoleExceedsActorPermissions
     */
    public function ensureRolesCanBeSetBy(User $actor, array $roleIds): void
    {
        $roleIds = array_map(strtolower(...), $roleIds);
        $currentRoleIds = $this->roles()->pluck((new Role)->qualifyColumn('id'))->all();

        Role::ensureAssignableBy($actor, [
            ...array_diff($roleIds, $currentRoleIds),
            ...array_diff($currentRoleIds, $roleIds),
        ]);
    }

    /**
     * Refuse to give the user exactly these roles when that takes a role from its last holder.
     * The pivot guard holds this when the roles are synced; ask here to say so before.
     *
     * @param  array<int, string>  $roleIds
     *
     * @throws LastSuperAdminCannotBeRemoved
     */
    public function ensureSuperAdminRemains(array $roleIds): void
    {
        $removedRoleIds = array_diff(
            $this->roles()->pluck((new Role)->qualifyColumn('id'))->all(),
            array_map(strtolower(...), $roleIds),
        );

        Role::query()
            ->whereKey($removedRoleIds)
            ->get()
            ->each(fn (Role $role) => $role->ensureCanLoseHolder($this->getKey()));
    }

    /**
     * @throws ProtectedAccountCannotBeDeleted
     * @throws LastSuperAdminCannotBeRemoved
     */
    public function ensureCanBeDeleted(): void
    {
        if ($this->getOriginal('is_protected')) {
            throw new ProtectedAccountCannotBeDeleted;
        }

        Role::query()
            ->where('name', SystemRole::SuperAdmin->value)
            ->get()
            ->each(fn (Role $role) => $role->ensureCanLoseHolder($this->getKey()));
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
    }

    protected function guardDelete(): void
    {
        $this->ensureCanBeDeleted();
    }
}
