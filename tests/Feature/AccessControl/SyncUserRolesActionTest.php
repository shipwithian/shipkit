<?php

use App\Actions\AccessControl\SyncUserRolesAction;
use App\Exceptions\RoleExceedsActorPermissions;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\Channel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    $this->actor = userWithPermissions(['assign roles', 'publish posts']);
    $this->user = User::factory()->create();
    $this->publisher = Role::create(['name' => 'publisher', 'guard_name' => 'web']);
    $this->publisher->givePermissionTo('publish posts');
    $this->archiver = Role::create(['name' => 'archiver', 'guard_name' => 'web']);
    $this->archiver->givePermissionTo(Permission::findOrCreate('archive posts', 'web'));
});

it('adds a role whose permissions the actor holds', function () {
    app(SyncUserRolesAction::class)->handle($this->actor, $this->user, [$this->publisher->id], Channel::web());

    expect($this->user->roles()->pluck('name')->all())->toBe(['publisher']);
});

it('refuses to add a role with a permission the actor lacks', function () {
    app(SyncUserRolesAction::class)->handle($this->actor, $this->user, [$this->archiver->id], Channel::web());
})->throws(RoleExceedsActorPermissions::class);

it('refuses to remove a role with a permission the actor lacks', function () {
    $this->user->assignRole($this->archiver);

    try {
        app(SyncUserRolesAction::class)->handle($this->actor, $this->user, [], Channel::web());
    } finally {
        expect($this->user->refresh()->hasRole($this->archiver))->toBeTrue();
    }
})->throws(RoleExceedsActorPermissions::class);

it('lets an actor who assigns permissions add and remove any role', function () {
    $actor = userWithPermissions(['assign roles', 'assign permissions']);
    $this->user->assignRole($this->archiver);

    app(SyncUserRolesAction::class)->handle($actor, $this->user, [$this->publisher->id], Channel::web());

    expect($this->user->roles()->pluck('name')->all())->toBe(['publisher']);
});

it('keeps a role the actor could not grant when it is left unchanged', function () {
    $this->user->assignRole($this->archiver);

    app(SyncUserRolesAction::class)->handle($this->actor, $this->user, [$this->archiver->id, $this->publisher->id], Channel::web());

    expect($this->user->roles()->pluck('name')->sort()->values()->all())->toBe(['archiver', 'publisher']);
});

it('treats an uppercase id as the role the user already holds', function () {
    $this->user->assignRole($this->archiver);

    // The actor lacks the role's permission, so reading this as a change would be refused.
    app(SyncUserRolesAction::class)->handle($this->actor, $this->user, [strtoupper($this->archiver->id)], Channel::web());

    expect($this->user->roles()->pluck('name')->all())->toBe(['archiver']);
});

it('refuses a change mixing an allowed and a forbidden role without applying either', function () {
    try {
        app(SyncUserRolesAction::class)->handle($this->actor, $this->user, [$this->publisher->id, $this->archiver->id], Channel::web());
    } finally {
        expect($this->user->roles()->exists())->toBeFalse();
    }
})->throws(RoleExceedsActorPermissions::class);

it('logs the change once the outer transaction commits, and never when it rolls back', function () {
    Log::spy();
    $sync = fn () => app(SyncUserRolesAction::class)->handle($this->actor, $this->user, [$this->publisher->id], Channel::web());

    DB::beginTransaction();
    $sync();
    DB::rollBack();

    Log::shouldNotHaveReceived('info');

    DB::transaction(function () use ($sync): void {
        $sync();

        Log::shouldNotHaveReceived('info');
    });

    Log::shouldHaveReceived('info')->once();
});
