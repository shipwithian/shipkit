<?php

namespace App\Queries\Auth;

use App\Models\OAuthClient;
use App\Models\OAuthToken;
use App\Models\User;

class ApiTokenQuery
{
    /**
     * Find one of the user's own working personal access tokens, whichever device it was issued to.
     *
     * Another user's token is indistinguishable from a missing one.
     */
    public function handle(User $actor, string $tokenId): OAuthToken
    {
        /** @var OAuthToken */
        return $actor->tokens()
            ->whereIn('client_id', OAuthClient::personalAccessIds())
            ->where('revoked', false)
            ->findOrFail($tokenId);
    }
}
