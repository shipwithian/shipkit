<?php

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Notifications\MemberAddedNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

it('redirects guests to the login page', function () {
    $this->post(route('users.store'), memberInput())->assertRedirect(route('login'));

    $this->assertDatabaseMissing('users', ['email' => 'ana@example.com']);
});

it('forbids users who do not manage users', function () {
    Notification::fake();

    $this->actingAs(userWithPermissions(['assign roles']))
        ->post(route('users.store'), memberInput())
        ->assertForbidden();

    $this->assertDatabaseMissing('users', ['email' => 'ana@example.com']);
    Notification::assertNothingSent();
});

it('rejects invalid input and adds nobody', function (array $input, string $field) {
    Notification::fake();

    $this->actingAs(userWithPermissions(['manage users resource']))
        ->post(route('users.store'), memberInput($input))
        ->assertSessionHasErrors($field);

    $this->assertDatabaseMissing('users', ['email' => 'ana@example.com']);
    Notification::assertNothingSent();
})->with([
    'no name' => [['name' => ' '], 'name'],
    'a malformed email' => [['email' => 'ana'], 'email'],
    'no role' => [['role' => null], 'role'],
    'an unknown role' => [['role' => '00000000-0000-7000-8000-000000000000'], 'role'],
]);

it('says clearly that an email is taken, whatever its case', function () {
    User::factory()->create(['email' => 'ana@example.com']);

    $this->actingAs(userWithPermissions(['manage users resource']))
        ->post(route('users.store'), memberInput(['email' => 'Ana@Example.com']))
        ->assertSessionHasErrors(['email' => 'Someone with this email already has an account.']);

    expect(User::query()->where('email', 'ana@example.com')->count())->toBe(1);
});

it('adds an unverified member with the role and emails them a link', function () {
    Notification::fake();
    $input = memberInput(['email' => 'Ana@Example.com']);

    $this->actingAs(userWithPermissions(['manage users resource']))
        ->post(route('users.store'), $input)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('users.index'));

    $member = User::query()->where('email', 'ana@example.com')->sole();

    expect($member)
        ->name->toBe('Ana Cruz')
        ->email_verified_at->toBeNull()
        ->and($member->roles->modelKeys())->toBe([$input['role']]);
    Notification::assertSentTo($member, MemberAddedNotification::class);
});

it('never shows or sends the random password', function () {
    Notification::fake();
    Str::createRandomStringsUsing(fn (int $length): string => str_repeat('x', $length));

    $response = $this->actingAs(userWithPermissions(['manage users resource']))
        ->post(route('users.store'), memberInput());

    Str::createRandomStringsNormally();
    $member = User::query()->where('email', 'ana@example.com')->sole();

    expect(Hash::check(str_repeat('x', 64), $member->password))->toBeTrue()
        ->and(json_encode($response->getSession()->all()))->not->toContain(str_repeat('x', 64));
    Notification::assertSentTo($member, MemberAddedNotification::class, fn (MemberAddedNotification $notification): bool => ! str_contains((string) $notification->toMail($member)->render(), str_repeat('x', 64)));
});

it('refuses a role the actor may not assign and leaves no account behind', function () {
    Notification::fake();
    $publisher = Role::create(['name' => 'publisher', 'guard_name' => 'web']);
    $publisher->givePermissionTo(Permission::findOrCreate('publish posts', 'web'));

    $this->actingAs(userWithPermissions(['manage users resource']))
        ->post(route('users.store'), memberInput(['role' => $publisher->id]))
        ->assertSessionHasErrors('roles');

    $this->assertDatabaseMissing('users', ['email' => 'ana@example.com']);
    Notification::assertNothingSent();
});

it('lets the member set a password through the link, which verifies their email', function () {
    Notification::fake();
    $this->actingAs(userWithPermissions(['manage users resource']))->post(route('users.store'), memberInput());
    $this->post(route('logout'));
    $member = User::query()->where('email', 'ana@example.com')->sole();

    /** @var MemberAddedNotification $notification */
    $notification = Notification::sent($member, MemberAddedNotification::class)->sole();
    $link = $notification->toMail($member)->actionUrl;

    $this->get($link)->assertOk();
    $this->post(route('password.update'), [
        'token' => $notification->token,
        'email' => 'ana@example.com',
        'password' => 'a-new-password',
        'password_confirmation' => 'a-new-password',
    ])->assertSessionHasNoErrors();
    $this->post(route('login.store'), ['email' => 'ana@example.com', 'password' => 'a-new-password']);

    $this->assertAuthenticatedAs($member);
    expect($member->refresh()->hasVerifiedEmail())->toBeTrue();
});

/**
 * @param  array<string, mixed>  $input
 * @return array<string, mixed>
 */
function memberInput(array $input = []): array
{
    return [
        'name' => 'Ana Cruz',
        'email' => 'ana@example.com',
        'role' => Role::findOrCreate('editor', 'web')->id,
        ...$input,
    ];
}
