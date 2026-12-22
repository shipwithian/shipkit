<?php

namespace App\Queries\AccessControl;

use App\Models\InviteLink;
use Illuminate\Database\Eloquent\Collection;

class InviteLinkListQuery
{
    /**
     * Up to 50 invite links with their role, its permissions, and their creator. Links that still
     * work come first, so a link someone may need to revoke is never pushed out by dead ones.
     *
     * @return Collection<int, InviteLink>
     */
    public function handle(): Collection
    {
        return InviteLink::query()
            ->with(['role:id,name', 'role.permissions:id', 'creator:id,name'])
            ->orderByRaw(
                'case when role_id is not null and revoked_at is null and (expires_at is null or expires_at > ?) and (max_uses is null or uses_count < max_uses) then 0 else 1 end',
                [now()],
            )
            ->latest()
            ->latest('id')
            ->limit(50)
            ->get();
    }
}
