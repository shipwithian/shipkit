<?php

namespace App\Actions\Auth;

use App\Models\User;
use App\Notifications\ApiVerifyEmailNotification;

class SendApiEmailVerificationAction
{
    /**
     * Send the acting user a link that verifies their email address through the API.
     */
    public function handle(User $actor): void
    {
        $actor->notify(new ApiVerifyEmailNotification);
    }
}
