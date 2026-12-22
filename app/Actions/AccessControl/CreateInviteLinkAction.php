<?php

namespace App\Actions\AccessControl;

use App\Exceptions\RoleExceedsActorPermissions;
use App\Models\InviteLink;
use App\Models\Role;
use App\Models\User;
use App\Support\Channel;
use Carbon\CarbonImmutable;

class CreateInviteLinkAction
{
    /**
     * Create a reusable invite link for a role the actor is allowed to assign.
     *
     * @throws RoleExceedsActorPermissions
     */
    public function handle(
        User $actor,
        string $roleId,
        Channel $channel,
        ?string $label = null,
        ?CarbonImmutable $expiresAt = null,
        ?int $maxUses = null,
    ): InviteLink {
        Role::ensureAssignableBy($actor, [$roleId]);

        $token = InviteLink::generateToken();

        $inviteLink = InviteLink::query()->create([
            'label' => $label !== null && trim($label) !== '' ? trim($label) : null,
            'role_id' => $roleId,
            'created_by' => $actor->id,
            'token' => $token,
            'token_hash' => InviteLink::hashToken($token),
            'max_uses' => $maxUses,
            'uses_count' => 0,
            'expires_at' => $expiresAt,
        ]);

        $channel->logInfo('Invite link created', [
            'actor_id' => $actor->id,
            'invite_link_id' => $inviteLink->id,
            'role_id' => $roleId,
        ]);

        return $inviteLink;
    }
}
