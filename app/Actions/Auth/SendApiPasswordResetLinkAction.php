<?php

namespace App\Actions\Auth;

use Illuminate\Support\Facades\Password;

class SendApiPasswordResetLinkAction
{
    /**
     * Send a password reset link to the account these credentials name, through Fortify's broker.
     *
     * @param  array<string, string>  $credentials
     * @return string the broker's status, such as Password::RESET_LINK_SENT or Password::RESET_THROTTLED
     */
    public function handle(array $credentials): string
    {
        return Password::broker(config('fortify.passwords'))->sendResetLink($credentials);
    }
}
