<?php

use App\Actions\AccessControl\AcceptInviteLinkAction;
use App\Exceptions\InviteLinkCannotBeUsed;
use App\Models\InviteLink;
use App\Models\Role;
use App\Models\User;
use App\Support\Channel;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;

/*
 * Proves that `AcceptInviteLinkAction` serializes concurrent sign-ups against an invite link's
 * max_uses limit using `lockForUpdate()`.
 */

pest()->group('concurrency');

beforeEach(function () {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Row locks need Postgres: run with DB_CONNECTION=pgsql.');
    }

    $connection = config('database.connections.'.config('database.default'));

    config([
        'database.connections.holder' => $connection,
        'database.connections.contender' => $connection,
    ]);

    DB::connection('contender')->statement("set lock_timeout = '1s'");
});

afterEach(function () {
    // Disconnecting rolls back an open transaction and releases its locks.
    DB::purge('holder');
    DB::purge('contender');

    // The cases commit through their own connections, which RefreshDatabase cannot roll back.
    RefreshDatabaseState::$migrated = false;
});

it('lets only one of two concurrent acceptances consume the last slot of an invite link', function () {
    $token = onConnection('holder', function (): string {
        $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
        $inviteLink = InviteLink::factory()->maxUses(1)->create(['role_id' => $role->id]);

        return $inviteLink->token;
    });

    $action = app(AcceptInviteLinkAction::class);

    onConnection('holder', function () use ($action, $token) {
        DB::beginTransaction();
        $action->handle($token, 'First Member', 'first-concurrent@example.com', 'StrongPass!1234', Channel::web());
    });

    expectLockTimeout(fn () => onConnection(
        'contender',
        fn () => $action->handle($token, 'Second Member', 'second-concurrent@example.com', 'StrongPass!1234', Channel::web()),
    ));

    onConnection('holder', fn () => DB::commit());

    expect(fn () => onConnection(
        'contender',
        fn () => $action->handle($token, 'Second Member', 'second-concurrent@example.com', 'StrongPass!1234', Channel::web()),
    ))->toThrow(InviteLinkCannotBeUsed::class);

    expect(onConnection('contender', fn (): bool => User::query()->where('email', 'second-concurrent@example.com')->exists()))
        ->toBeFalse();
});
