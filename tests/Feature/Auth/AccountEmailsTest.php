<?php

use App\Models\User;
use App\Notifications\ApiVerifyEmailNotification;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Notification;

it('sends each account email in the app\'s own words, with its own link', function (Notification $notification, string $subject, string $linkPath) {
    $user = User::factory()->unverified()->create(['email' => 'ana@example.com']);

    $user->notify($notification);

    $email = sentEmail();

    expect($email->getSubject())->toBe($subject)
        ->and(html_entity_decode((string) $email->getHtmlBody(), ENT_QUOTES))
        ->toContain($subject, $linkPath, 'apple-touch-icon.png', config('app.name'))
        ->not->toContain('Hello!', 'Regards')
        ->and((string) $email->getTextBody())
        ->toContain($subject, $linkPath)
        ->not->toContain('Hello!', 'Regards', '<', '# ');
})->with([
    'password reset' => [fn () => new ResetPassword('the-token'), 'Reset your password', '/reset-password/the-token?email=ana%40example.com'],
    'web verification' => [fn () => new VerifyEmail, 'Confirm your email address', '/email/verify/'],
    'API verification' => [fn () => new ApiVerifyEmailNotification, 'Confirm your email address', '/api/v1/email/verify/'],
]);
