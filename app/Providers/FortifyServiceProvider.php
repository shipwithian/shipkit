<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Http\Props\Auth\ForgotPasswordProps;
use App\Http\Props\Auth\LoginProps;
use App\Http\Props\Auth\RegisterProps;
use App\Http\Props\Auth\ResetPasswordProps;
use App\Http\Props\Auth\VerifyEmailProps;
use App\Models\Passkey;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Passkeys\Passkeys;
use SensitiveParameter;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureEmails();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
        Passkeys::usePasskeyModel(Passkey::class);
    }

    /**
     * Configure Fortify views.
     */
    /**
     * Write the password reset and email verification emails in the app's own words, shown in
     * `resources/views/vendor/notifications/email.blade.php`. The API's verification email extends
     * VerifyEmail, so it uses the same words.
     */
    private function configureEmails(): void
    {
        ResetPassword::toMailUsing(fn (User $user, #[SensitiveParameter] string $token): MailMessage => (new MailMessage)
            ->markdown('notifications::email', [
                'eyebrow' => __('Password reset'),
                'footer' => __('You got this email because someone asked to reset the password for this address.'),
            ])
            ->subject(__('Reset your password'))
            ->greeting(__('Reset your password'))
            ->line(__('Choose a new password to get back into your :app account.', ['app' => config()->string('app.name')]))
            ->action(__('Choose a new password'), route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()]))
            ->line(__('This link works for :count minutes.', ['count' => self::resetLinkMinutes()]))
            ->line(__('If you did not ask for this, ignore this email. Your password stays the same.')));

        VerifyEmail::toMailUsing(fn (User $user, string $url): MailMessage => (new MailMessage)
            ->markdown('notifications::email', [
                'eyebrow' => __('Verify email'),
                'footer' => __('You got this email because this address was used for a :app account.', ['app' => config()->string('app.name')]),
            ])
            ->subject(__('Confirm your email address'))
            ->greeting(__('Confirm your email address'))
            ->line(__('Confirm that this address is yours to finish setting up your :app account.', ['app' => config()->string('app.name')]))
            ->action(__('Confirm email address'), $url)
            ->line(__('This link works for :count minutes.', ['count' => self::verificationLinkMinutes()]))
            ->line(__('If you do not have an account with us, ignore this email.')));
    }

    /**
     * How long a password reset link works, from the password broker Fortify uses.
     */
    private static function resetLinkMinutes(): int
    {
        return config()->integer('auth.passwords.'.config()->string('fortify.passwords').'.expire');
    }

    /**
     * How long an email verification link works.
     */
    private static function verificationLinkMinutes(): int
    {
        return config()->integer('auth.verification.expire', 60);
    }

    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', new LoginProps(
            canResetPassword: Features::enabled(Features::resetPasswords()),
            status: $request->session()->get('status'),
        )));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/reset-password', new ResetPasswordProps(
            email: $request->string('email')->toString() ?: null,
            token: (string) $request->route('token'),
            passwordRules: Password::defaults()->toPasswordRulesString(),
        )));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/forgot-password', new ForgotPasswordProps(
            status: $request->session()->get('status'),
        )));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/verify-email', new VerifyEmailProps(
            status: $request->session()->get('status'),
        )));

        Fortify::registerView(fn () => Inertia::render('auth/register', new RegisterProps(
            passwordRules: Password::defaults()->toPasswordRulesString(),
        )));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor-challenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('api-register', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        RateLimiter::for('api-two-factor', function (Request $request) {
            $throttleKey = hash('sha256', (string) $request->input('challenge_token')).'|'.$request->ip();

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('api-password-reset', function (Request $request) {
            $throttleKey = Str::transliterate(
                Str::lower((string) $request->input(Fortify::email())).'|'.$request->ip(),
            );

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('api-verification', function (Request $request) {
            return Limit::perMinute(6)->by(
                (string) $request->user()?->getAuthIdentifier().'|'.$request->ip(),
            );
        });

        RateLimiter::for('passkeys', function (Request $request) {
            return Limit::perMinute(10)->by(
                ($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
    }
}
