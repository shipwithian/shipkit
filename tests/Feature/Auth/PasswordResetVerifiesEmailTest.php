<?php

use App\Actions\Auth\RevokeAllApiAccessAction;
use App\Actions\Fortify\ResetUserPassword;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Password;

it('verifies the email address when the password is reset on the web', function () {
    Event::fake([Verified::class]);
    $user = User::factory()->unverified()->create();

    $this->post(route('password.update'), [
        'token' => Password::broker()->createToken($user),
        'email' => $user->email,
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertSessionHasNoErrors();

    expect($user->refresh()->hasVerifiedEmail())->toBeTrue();
    Event::assertDispatchedTimes(Verified::class, 1);
});

it('verifies the email address when the password is reset through the API', function () {
    Event::fake([Verified::class]);
    $user = User::factory()->unverified()->create();

    $this->postJson('/api/v1/reset-password', [
        'token' => Password::broker()->createToken($user),
        'email' => $user->email,
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertOk();

    expect($user->refresh()->hasVerifiedEmail())->toBeTrue();
    Event::assertDispatchedTimes(Verified::class, 1);
});

it('keeps the original verification time of an already verified address', function () {
    Event::fake([Verified::class]);
    $user = User::factory()->create(['email_verified_at' => now()->subYear()]);
    $verifiedAt = $user->email_verified_at;

    $this->post(route('password.update'), [
        'token' => Password::broker()->createToken($user),
        'email' => $user->email,
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertSessionHasNoErrors();

    expect($user->refresh()->email_verified_at->equalTo($verifiedAt))->toBeTrue();
    Event::assertNotDispatched(Verified::class);
});

it('announces the verification only once the reset has revoked every token', function () {
    Event::fake([Verified::class]);
    $user = User::factory()->unverified()->create();
    $this->mock(RevokeAllApiAccessAction::class)
        ->shouldReceive('handle')
        ->andThrow(new RuntimeException('Revocation failed.'));

    expect(fn () => app(ResetUserPassword::class)->reset($user, [
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ]))->toThrow(RuntimeException::class, 'Revocation failed.');

    Event::assertNotDispatched(Verified::class);
});
