<?php

namespace App\Queries\AccessControl;

use App\Models\InviteLink;

class InviteLinkFindQuery
{
    /**
     * Find one invite link by id with its role and creator loaded, or null when not found.
     */
    public function handle(string $inviteLinkId): ?InviteLink
    {
        return InviteLink::query()
            ->with(['role:id,name', 'creator:id,name'])
            ->find($inviteLinkId);
    }
}
