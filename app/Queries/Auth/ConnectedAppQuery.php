<?php

namespace App\Queries\Auth;

use App\Models\OAuthClient;
use App\Models\User;

class ConnectedAppQuery
{
    /**
     * Find one of the apps the actor has connected. An app the actor never approved, or another
     * user's app, is indistinguishable from a missing one.
     */
    public function handle(User $actor, string $clientId): OAuthClient
    {
        /** @var OAuthClient */
        return OAuthClient::query()
            ->connectedTo($actor)
            ->where('oauth_clients.id', $clientId)
            ->firstOrFail();
    }
}
