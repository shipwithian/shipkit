<?php

namespace App\Notifications;

use Closure;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Welcomes a member an admin added, with a password reset link to set their first password.
 */
class MemberAddedNotification extends ResetPassword
{
    /**
     * Declared again so this email keeps its own text: the password reset email's text is set on
     * the parent's property, which this class would otherwise share.
     *
     * @var (Closure(mixed, string): MailMessage)|null
     */
    public static $toMailCallback;

    /**
     * @param  string  $url
     */
    protected function buildMailMessage($url): MailMessage
    {
        $app = config()->string('app.name');

        return (new MailMessage)
            ->markdown('notifications::email', [
                'eyebrow' => __('Welcome'),
                'footer' => __('You got this email because an admin added this address to :app.', ['app' => $app]),
            ])
            ->subject(__('Set your password for :app', ['app' => $app]))
            ->greeting(__('You have a :app account', ['app' => $app]))
            ->line(__('An admin created it for you. Set a password to start signing in.'))
            ->action(__('Set password'), $url)
            ->line(__('This link works for :count minutes. After that, choose "Forgot password?" on the sign-in page to get a new one.', [
                'count' => config()->integer('auth.passwords.'.config()->string('fortify.passwords').'.expire'),
            ]))
            ->line(__('If you did not expect this email, you can ignore it.'));
    }
}
