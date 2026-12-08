<?php

namespace App\Services\Auth;

class ApiTwoFactorChallengeCache
{
    /**
     * The cache key, and lock name, for an API two-factor challenge. The token is hashed so the
     * cache never holds a usable challenge token.
     */
    public function key(string $challengeToken): string
    {
        return 'api-two-factor:'.hash('sha256', $challengeToken);
    }
}
