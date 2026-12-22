<?php

namespace App\Http\Props\AccessControl;

use App\Models\InviteLink;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One invite link row on `users/index`. The address is there only while the link works and the
 * viewer may give its role.
 */
#[TypeScript]
final readonly class InviteLinkListItem
{
    public function __construct(
        public string $id,
        public ?string $label,
        public ?string $role_name,
        public ?string $creator_name,
        public ?string $url,
        public int $uses_count,
        public ?int $max_uses,
        public string $status,
        public ?string $expires_at,
        public string $created_at,
        public InviteLinkAbilities $can,
    ) {}

    public static function from(InviteLink $inviteLink, InviteLinkAbilities $can): self
    {
        return new self(
            id: $inviteLink->id,
            label: $inviteLink->label,
            role_name: $inviteLink->role?->name,
            creator_name: $inviteLink->creator?->name,
            url: $can->viewUrl && $inviteLink->isActive() ? $inviteLink->url() : null,
            uses_count: $inviteLink->uses_count,
            max_uses: $inviteLink->max_uses,
            status: $inviteLink->status()->value,
            expires_at: $inviteLink->expires_at?->toIso8601String(),
            created_at: $inviteLink->created_at->toIso8601String(),
            can: $can,
        );
    }
}
