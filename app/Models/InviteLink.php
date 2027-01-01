<?php

namespace App\Models;

use App\Concerns\GuardsInvariants;
use App\Enums\InviteLinkStatus;
use App\Exceptions\InviteLinkAlreadyRevoked;
use App\Exceptions\InviteLinkCannotBeUsed;
use Carbon\CarbonImmutable;
use Database\Factories\InviteLinkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A link that lets new people create their own account with a role chosen in advance. The token is
 * stored encrypted, so the link can be copied again, and hashed, so it can be looked up.
 *
 * @property string $id
 * @property string|null $label
 * @property string|null $role_id
 * @property string|null $created_by
 * @property string $token
 * @property string $token_hash
 * @property int|null $max_uses
 * @property int $uses_count
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $revoked_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Role|null $role
 * @property-read User|null $creator
 */
#[Fillable(['label', 'role_id', 'created_by', 'token', 'token_hash', 'max_uses', 'uses_count', 'expires_at', 'revoked_at'])]
#[Hidden(['token', 'token_hash'])]
class InviteLink extends Model
{
    /** @use HasFactory<InviteLinkFactory> */
    use GuardsInvariants, HasFactory, HasUuids, Prunable;

    /**
     * How long a link stays listed after it stops working.
     */
    public const int KEEP_UNUSABLE_DAYS = 90;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'max_uses' => 'integer',
            'uses_count' => 'integer',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public static function generateToken(): string
    {
        return Str::random(40);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isExhausted(): bool
    {
        return $this->max_uses !== null && $this->uses_count >= $this->max_uses;
    }

    public function isActive(): bool
    {
        return $this->role_id !== null
            && ! $this->isRevoked()
            && ! $this->isExpired()
            && ! $this->isExhausted();
    }

    /**
     * Put the links that still work first. It says in SQL what {@see self::isActive()} says, so
     * change them together.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function activeFirst(Builder $query): void
    {
        $query->orderByRaw(
            'case when role_id is not null and revoked_at is null and (expires_at is null or expires_at > ?) and (max_uses is null or uses_count < max_uses) then 0 else 1 end',
            [now()],
        );
    }

    /**
     * The links that stopped working long enough ago to delete, once a day (`routes/console.php`).
     * One that ran out of sign-ups last changed with its last sign-up. One that lost its role has no
     * date for that, because the database clears the role, so it stays until it expires or is revoked.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        $cutoff = now()->subDays(self::KEEP_UNUSABLE_DAYS);

        return self::query()->where(fn (Builder $query) => $query
            ->where('revoked_at', '<=', $cutoff)
            ->orWhere('expires_at', '<=', $cutoff)
            ->orWhere(fn (Builder $query) => $query
                ->where('updated_at', '<=', $cutoff)
                ->whereColumn('uses_count', '>=', 'max_uses')));
    }

    public function status(): InviteLinkStatus
    {
        if ($this->isRevoked() || $this->role_id === null) {
            return InviteLinkStatus::Revoked;
        }

        if ($this->isExpired()) {
            return InviteLinkStatus::Expired;
        }

        if ($this->isExhausted()) {
            return InviteLinkStatus::Exhausted;
        }

        return InviteLinkStatus::Active;
    }

    public function url(): string
    {
        return route('invites.show', ['token' => $this->token]);
    }

    /**
     * @throws InviteLinkAlreadyRevoked
     */
    public function ensureCanBeRevoked(): void
    {
        if ($this->isRevoked()) {
            throw new InviteLinkAlreadyRevoked;
        }
    }

    /**
     * @throws InviteLinkAlreadyRevoked
     */
    public function ensureRevocationIsPermanent(): void
    {
        if ($this->getOriginal('revoked_at') !== null && $this->isDirty('revoked_at')) {
            throw new InviteLinkAlreadyRevoked;
        }
    }

    /**
     * @throws InviteLinkCannotBeUsed
     */
    public function ensureCanAcceptUse(): void
    {
        if (! $this->isDirty('uses_count')) {
            return;
        }

        $previousUses = (int) $this->getOriginal('uses_count');

        if ($this->uses_count <= $previousUses) {
            return;
        }

        if ($this->getOriginal('revoked_at') !== null || $this->isRevoked() || $this->isExpired() || $this->role_id === null) {
            throw new InviteLinkCannotBeUsed;
        }

        if ($this->max_uses !== null && $this->uses_count > $this->max_uses) {
            throw new InviteLinkCannotBeUsed;
        }
    }

    protected function guardUpdate(): void
    {
        $this->ensureRevocationIsPermanent();
        $this->ensureCanAcceptUse();
    }
}
