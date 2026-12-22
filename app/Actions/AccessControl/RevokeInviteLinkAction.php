<?php

namespace App\Actions\AccessControl;

use App\Exceptions\InviteLinkAlreadyRevoked;
use App\Models\InviteLink;
use App\Models\User;
use App\Support\Channel;

class RevokeInviteLinkAction
{
    /**
     * Permanently revoke an invite link so nobody else can use it.
     *
     * @throws InviteLinkAlreadyRevoked
     */
    public function handle(User $actor, InviteLink $inviteLink, Channel $channel): InviteLink
    {
        if ($inviteLink->isRevoked()) {
            throw new InviteLinkAlreadyRevoked;
        }

        $inviteLink->revoked_at = now();
        $inviteLink->save();

        $channel->logInfo('Invite link revoked', [
            'actor_id' => $actor->id,
            'invite_link_id' => $inviteLink->id,
        ]);

        return $inviteLink;
    }
}
