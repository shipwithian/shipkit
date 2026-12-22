<?php

use App\Enums\ApiScope;
use App\Http\Controllers\Api\HealthCheckController;
use App\Http\Controllers\Api\V1\ApiTokenController;
use App\Http\Controllers\Api\V1\AuthenticationController;
use App\Http\Controllers\Api\V1\CurrentUserController;
use App\Http\Controllers\Api\V1\EmailVerificationController;
use App\Http\Controllers\Api\V1\PasswordResetController;
use App\Http\Middleware\RecordApiTokenUse;
use App\Support\AppDomains;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\Http\Middleware\CheckToken;

Route::get('up', HealthCheckController::class)->name('api.health');

AppDomains::group(AppDomains::appDomain(), function (): void {
    Route::prefix('v1')
        ->group(function (): void {
            Route::post('register', [AuthenticationController::class, 'register'])
                ->middleware('throttle:api-register')
                ->name('api.v1.auth.register');

            Route::post('login', [AuthenticationController::class, 'login'])
                ->middleware('throttle:login')
                ->name('api.v1.auth.login');

            Route::post('two-factor-challenge', [AuthenticationController::class, 'twoFactorChallenge'])
                ->middleware('throttle:api-two-factor')
                ->name('api.v1.auth.two-factor-challenge');

            Route::post('forgot-password', [PasswordResetController::class, 'send'])
                ->middleware('throttle:api-password-reset')
                ->name('api.v1.password.email');

            Route::post('reset-password', [PasswordResetController::class, 'reset'])
                ->middleware('throttle:api-password-reset')
                ->name('api.v1.password.update');

            Route::get('email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
                ->whereUuid('id')
                ->middleware(['signed', 'throttle:6,1'])
                ->name('api.v1.email.verify');

            Route::middleware(['auth:api', CheckToken::using(ApiScope::Api->value), RecordApiTokenUse::class])->group(function (): void {
                Route::post('logout', [AuthenticationController::class, 'logout'])
                    ->middleware('throttle:api-write')
                    ->name('api.v1.auth.logout');

                Route::get('user', CurrentUserController::class)
                    ->name('api.v1.user');

                Route::get('tokens', [ApiTokenController::class, 'index'])
                    ->name('api.v1.tokens.index');

                Route::post('tokens', [ApiTokenController::class, 'store'])
                    ->middleware('throttle:api-write')
                    ->name('api.v1.tokens.store');

                Route::delete('tokens/{token}', [ApiTokenController::class, 'destroy'])
                    ->where('token', '[A-Za-z0-9]+')
                    ->middleware('throttle:api-write')
                    ->name('api.v1.tokens.destroy');

                Route::post('email/verification-notification', [EmailVerificationController::class, 'send'])
                    ->middleware('throttle:api-verification')
                    ->name('api.v1.email.verification-notification');
            });
        });
});
