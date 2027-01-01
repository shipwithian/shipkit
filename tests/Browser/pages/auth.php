<?php

use App\Models\InviteLink;
use App\Models\User;
use Illuminate\Support\Facades\Password;

/**
 * The sign-in, sign-up, and consent pages.
 */
return [
    'auth/login' => fn (): string => route('login'),
    'auth/register' => fn (): string => route('register'),
    'auth/forgot-password' => fn (): string => route('password.request'),
    'auth/reset-password' => function (): string {
        $user = User::factory()->create();

        return route('password.reset', ['token' => Password::createToken($user), 'email' => $user->email]);
    },
    'auth/verify-email' => fn (): string => pageAs(User::factory()->unverified()->create(), route('verification.notice')),
    'auth/confirm-password' => fn (): string => pageAs(User::factory()->create(), route('password.confirm')),
    'auth/two-factor-challenge' => function (): string {
        test()->withSession(['login.id' => User::factory()->withTwoFactor()->create()->getKey()]);

        return route('two-factor.login');
    },
    'auth/oauth-authorize' => fn (): string => pageAs(User::factory()->create(), url('/oauth/authorize?'.http_build_query([
        'client_id' => (string) oauthApp()->getKey(),
        'redirect_uri' => 'https://partner.test/callback',
        'response_type' => 'code',
        'scope' => 'api',
        'state' => 'state-123',
        'code_challenge' => strtr(rtrim(base64_encode(hash('sha256', 'verifier', true)), '='), '+/', '-_'),
        'code_challenge_method' => 'S256',
    ]))),
    'auth/accept-invite' => fn (): string => route('invites.show', InviteLink::factory()->create()->token),
    'auth/invite-unavailable' => fn (): string => route('invites.show', 'unknown-token'),
];
