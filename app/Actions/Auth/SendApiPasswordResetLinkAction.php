<?php

namespace App\Actions\Auth;

use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Fortify;

class SendApiPasswordResetLinkAction
{
    /**
     * Send a password reset link to the account with this email, through Fortify's broker.
     *
     * @return string the broker's status, such as Password::RESET_LINK_SENT or Password::RESET_THROTTLED
     */
    public function handle(string $email): string
    {
        return Password::broker(config('fortify.passwords'))->sendResetLink([Fortify::email() => $email]);
    }
}
