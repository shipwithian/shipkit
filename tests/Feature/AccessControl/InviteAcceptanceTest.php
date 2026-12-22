<?php

use App\Actions\AccessControl\AcceptInviteLinkAction;
use App\Exceptions\InviteLinkCannotBeUsed;
use App\Models\InviteLink;
use App\Models\Role;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use App\Support\Channel;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

describe('show', function () {
    it('renders the invite acceptance page with private headers for an active link', function () {
        $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
        $inviteLink = InviteLink::factory()->create(['role_id' => $role->id]);

        $response = $this->get(route('invites.show', ['token' => $inviteLink->token]));

        $response->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/accept-invite')
                ->where('token', $inviteLink->token)
                ->where('roleName', 'editor')
                ->has('passwordRules')
            );
    });

    it('returns the unavailable page with 404 for unknown, expired, revoked, exhausted, or roleless links', function (Closure $makeToken) {
        $token = $makeToken();

        $this->get(route('invites.show', ['token' => $token]))
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->component('auth/invite-unavailable'));
    })->with([
        'unknown' => fn (): string => str_repeat('a', 40),
        'expired' => fn (): string => InviteLink::factory()->expired()->create()->token,
        'revoked' => fn (): string => InviteLink::factory()->revoked()->create()->token,
        'exhausted' => fn (): string => InviteLink::factory()->exhausted(2)->create()->token,
        'deleted role' => function (): string {
            $role = Role::create(['name' => 'temporary-role', 'guard_name' => 'web']);
            $inviteLink = InviteLink::factory()->create(['role_id' => $role->id]);
            $role->delete();

            return $inviteLink->token;
        },
    ]);

    it('redirects signed-in users to the dashboard', function () {
        $user = User::factory()->create();
        $inviteLink = InviteLink::factory()->create();

        $this->actingAs($user)
            ->get(route('invites.show', ['token' => $inviteLink->token]))
            ->assertRedirect(route('dashboard'));
    });
});

describe('store', function () {
    it('creates an unverified user with the invite role, sends verification email, signs them in, and increments uses', function () {
        Notification::fake();

        $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
        $inviteLink = InviteLink::factory()->maxUses(2)->create(['role_id' => $role->id]);

        $this->post(route('invites.store', ['token' => $inviteLink->token]), [
            'name' => 'Alex Rivera',
            'email' => 'Alex@Example.com',
            'password' => 'StrongPass!1234',
            'password_confirmation' => 'StrongPass!1234',
        ])->assertRedirect(route('verification.notice'));

        $user = User::query()->where('email', 'alex@example.com')->firstOrFail();

        expect($user->name)->toBe('Alex Rivera');
        expect($user->email_verified_at)->toBeNull();
        expect($user->hasRole($role))->toBeTrue();
        expect($inviteLink->fresh()->uses_count)->toBe(1);

        $this->assertAuthenticatedAs($user);
        Notification::assertSentTo($user, VerifyEmailNotification::class);
    });

    it('allows reuse up to max_uses and rejects the next attempt', function () {
        Notification::fake();

        $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
        $inviteLink = InviteLink::factory()->maxUses(2)->create(['role_id' => $role->id]);
        $action = app(AcceptInviteLinkAction::class);

        $action->handle($inviteLink->token, 'First Member', 'first@example.com', 'StrongPass!1234', Channel::web());
        $action->handle($inviteLink->token, 'Second Member', 'second@example.com', 'StrongPass!1234', Channel::web());

        expect($inviteLink->fresh()->uses_count)->toBe(2);
        expect($inviteLink->fresh()->isExhausted())->toBeTrue();

        expect(fn () => $action->handle($inviteLink->token, 'Third Member', 'third@example.com', 'StrongPass!1234', Channel::web()))
            ->toThrow(InviteLinkCannotBeUsed::class);

        $this->assertDatabaseMissing('users', ['email' => 'third@example.com']);
    });

    it('validates duplicate email without incrementing uses_count', function () {
        User::factory()->create(['email' => 'taken@example.com']);
        $inviteLink = InviteLink::factory()->maxUses(1)->create();

        $this->post(route('invites.store', ['token' => $inviteLink->token]), [
            'name' => 'Duplicate',
            'email' => 'TAKEN@example.com',
            'password' => 'StrongPass!1234',
            'password_confirmation' => 'StrongPass!1234',
        ])->assertSessionHasErrors('email');

        expect($inviteLink->fresh()->uses_count)->toBe(0);
    });

    it('returns to the invite after a mistake, whatever other page was opened since', function () {
        $inviteLink = InviteLink::factory()->create();
        $this->get(route('invites.show', $inviteLink->token));
        $this->get(route('login'));

        $this->post(route('invites.store', $inviteLink->token), ['name' => ''])
            ->assertSessionHasErrors('name')
            ->assertRedirect(route('invites.show', $inviteLink->token));
    });

    it('refuses accepting an expired or revoked invite link', function (Closure $makeInvite) {
        $inviteLink = $makeInvite();

        $this->post(route('invites.store', ['token' => $inviteLink->token]), [
            'name' => 'Late Joiner',
            'email' => 'late@example.com',
            'password' => 'StrongPass!1234',
            'password_confirmation' => 'StrongPass!1234',
        ])->assertSessionHasErrors('invite');

        $this->assertDatabaseMissing('users', ['email' => 'late@example.com']);
    })->with([
        'expired' => fn (): InviteLink => InviteLink::factory()->expired()->create(),
        'revoked' => fn (): InviteLink => InviteLink::factory()->revoked()->create(),
    ]);
});

it('limits how often one address may open or accept invites, and keeps a refusal private', function () {
    foreach (range(1, 30) as $attempt) {
        $this->get(route('invites.show', 'unknown-token'))->assertNotFound();
    }

    $this->get(route('invites.show', 'unknown-token'))
        ->assertTooManyRequests()
        ->assertHeader('Referrer-Policy', 'no-referrer');

    foreach (range(1, 10) as $attempt) {
        $this->post(route('invites.store', 'unknown-token'))->assertSessionHasErrors('name');
    }

    $this->post(route('invites.store', 'unknown-token'))->assertTooManyRequests();
});
