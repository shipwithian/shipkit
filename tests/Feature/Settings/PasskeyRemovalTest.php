<?php

use App\Models\Passkey;
use App\Models\User;
use Illuminate\Support\Str;

it('gives a passkey a UUID, so its URL cannot be guessed', function () {
    expect(Str::isUuid(Passkey::factory()->create()->getKey()))->toBeTrue();
});

it('refuses to remove another user\'s passkey', function () {
    $passkey = Passkey::factory()->create();

    $this->actingAs(User::factory()->create())
        ->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('passkey.destroy', $passkey))
        ->assertForbidden();

    expect($passkey->fresh())->not->toBeNull();
});

it('removes the user\'s own passkey', function () {
    $user = User::factory()->create();
    $passkey = Passkey::factory()->for($user)->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('passkey.destroy', $passkey))
        ->assertRedirect();

    expect($passkey->fresh())->toBeNull();
});
