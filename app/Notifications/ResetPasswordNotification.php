<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\Attributes\Connection;

/**
 * The password reset email, sent once the response is out, so the page never waits for the mail
 * server. FortifyServiceProvider writes its text.
 */
#[Connection('deferred')]
class ResetPasswordNotification extends ResetPassword implements ShouldQueue
{
    use Queueable;
}
