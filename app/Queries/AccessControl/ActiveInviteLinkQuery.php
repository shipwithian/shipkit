<?php

namespace App\Queries\AccessControl;

use App\Models\InviteLink;

class ActiveInviteLinkQuery
{
    /**
     * Find an active invite link by its raw token, or null when unknown, expired, revoked, or exhausted.
     */
    public function handle(string $token): ?InviteLink
    {
        $inviteLink = InviteLink::query()
            ->with('role:id,name')
            ->where('token_hash', InviteLink::hashToken($token))
            ->first();

        if (! $inviteLink instanceof InviteLink || ! $inviteLink->isActive()) {
            return null;
        }

        return $inviteLink;
    }
}
