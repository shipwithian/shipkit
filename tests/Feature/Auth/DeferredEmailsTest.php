<?php

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;

it('sends account emails after the response, so no page waits for the mail server', function (Closure $request) {
    $responded = false;
    $sentAfterResponse = [];
    Event::listen(RequestHandled::class, function () use (&$responded): void {
        $responded = true;
    });
    Event::listen(MessageSending::class, function () use (&$responded, &$sentAfterResponse): void {
        $sentAfterResponse[] = $responded;
    });

    $request();

    expect($sentAfterResponse)->toBe([true])
        ->and(sentEmail()->getHtmlBody())->not->toBeEmpty();
    $this->assertDatabaseEmpty('jobs');
})->with([
    'password reset' => [fn () => test()->post(route('password.email'), ['email' => User::factory()->create()->email])],
    'web verification' => [fn () => test()->actingAs(User::factory()->unverified()->create())->post(route('verification.send'))],
    'API registration' => [fn () => test()->postJson('/api/v1/register', [
        'name' => 'Ana Cruz',
        'email' => 'ana@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'device_name' => 'phone',
    ])->assertCreated()],
    'a new member' => [function () {
        return test()->actingAs(userWithPermissions(['manage users resource']))->post(route('users.store'), [
            'name' => 'Ana Cruz',
            'email' => 'ana@example.com',
            'role' => Role::findOrCreate('editor', 'web')->id,
        ])->assertSessionHasNoErrors();
    }],
]);

it('reports an email that cannot be sent, and the page still works', function () {
    Exceptions::fake();
    Event::listen(MessageSending::class, fn () => throw new RuntimeException('The mail server is down.'));

    $this->post(route('password.email'), ['email' => User::factory()->create()->email])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'The mail server is down.');
    Exceptions::assertReportedCount(1);
});
