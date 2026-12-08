<?php

namespace App\Actions\Auth;

use App\Models\User;
use App\Services\Auth\ApiTwoFactorChallengeCache;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;

class CreateApiTwoFactorChallengeAction
{
    public function __construct(private readonly ApiTwoFactorChallengeCache $challengeCache) {}

    /**
     * @return array{challenge_token: string, expires_at: string}
     */
    public function handle(User $actor, string $deviceName): array
    {
        $challengeToken = Str::random(64);
        $expiresAt = now()->addMinutes(5);

        Cache::put($this->challengeCache->key($challengeToken), [
            'device_name' => $deviceName,
            'user_id' => $actor->getKey(),
        ], $expiresAt);

        TwoFactorAuthenticationChallenged::dispatch($actor);

        return [
            'challenge_token' => $challengeToken,
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }
}
