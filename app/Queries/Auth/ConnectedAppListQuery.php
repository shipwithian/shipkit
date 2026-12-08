<?php

namespace App\Queries\Auth;

use App\Models\OAuthClient;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class ConnectedAppListQuery
{
    /**
     * The apps the user has approved and not revoked, each with `approved_at` and `last_used_at`,
     * most recently approved first.
     *
     * @return Collection<int, OAuthClient>
     */
    public function handle(User $actor): Collection
    {
        return OAuthClient::query()
            ->connectedTo($actor)
            ->orderByDesc('connections.approved_at')
            ->get();
    }
}
