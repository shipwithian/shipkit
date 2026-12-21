<?php

use App\Models\User;

it('signs a user in and opens the dashboard', function () {
    $user = User::factory()->create();

    visit(route('login'))
        ->fill('email', $user->email)
        ->fill('password', 'password')
        ->press('Log in')
        ->assertPathIs('/dashboard')
        ->assertNoSmoke();

    $this->assertAuthenticatedAs($user);
});

it('moves focus to the email field and describes its error when sign-in fails', function () {
    $user = User::factory()->create();

    visit(route('login'))
        ->fill('email', $user->email)
        ->fill('password', 'wrong-password')
        ->press('Log in')
        ->assertSee(__('auth.failed'))
        ->assertAriaAttribute('#email', 'invalid', 'true')
        ->assertAriaAttribute('#email', 'describedby', 'email-error')
        ->assertPresent('#email:focus');

    $this->assertGuest();
});

it('returns focus to the code field when a two-factor code is wrong, then accepts a recovery code', function () {
    $user = User::factory()->withTwoFactor()->create();

    visit(route('login'))
        ->fill('email', $user->email)
        ->fill('password', 'password')
        ->press('Log in')
        ->assertPathIs('/two-factor-challenge')
        ->fill('code', '000000')
        ->press('Continue')
        ->assertPresent('input[name="code"][aria-invalid="true"]:focus')
        ->press('login using a recovery code')
        ->fill('recovery_code', 'recovery-code-1')
        ->press('Continue')
        ->assertPathIs('/dashboard');

    $this->assertAuthenticatedAs($user);
});
