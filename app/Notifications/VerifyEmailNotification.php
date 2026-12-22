<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\Attributes\Connection;

/**
 * The email verification email, sent once the response is out. FortifyServiceProvider writes its
 * text.
 */
#[Connection('deferred')]
class VerifyEmailNotification extends VerifyEmail implements ShouldQueue
{
    use Queueable;
}
