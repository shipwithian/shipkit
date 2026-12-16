<?php

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Assert one info line logged the change and named the web channel.
 */
function expectWebChannelLog(string $message): void
{
    Log::shouldHaveReceived('info')
        ->withArgs(fn (string $logged, array $context): bool => $logged === "{$message} via Web."
            && ($context['channel']['kind'] ?? null) === 'web')
        ->once();
}

beforeEach(function () {
    Log::spy();
});

it('logs creating a role with its channel', function () {
    $this->actingAs(userWithPermissions(['manage roles resource']))
        ->post(route('roles.store'), ['name' => 'editor'])
        ->assertSessionHasNoErrors();

    expectWebChannelLog('Role created');
});

it('logs deleting a role with its channel', function () {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);

    $this->actingAs(userWithPermissions(['manage roles resource']))
        ->delete(route('roles.destroy', $role))
        ->assertSessionHasNoErrors();

    expectWebChannelLog('Role deleted');
});

it('logs syncing a role\'s permissions with its channel', function () {
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $permission = Permission::create(['name' => 'publish posts', 'guard_name' => 'web']);

    $this->actingAs(userWithPermissions(['assign permissions']))
        ->put(route('roles.permissions.update', $role), ['permissions' => [$permission->id]])
        ->assertSessionHasNoErrors();

    expectWebChannelLog('Role permissions synced');
});

it('logs syncing a user\'s roles with its channel', function () {
    $user = User::factory()->create();

    $this->actingAs(userWithPermissions(['assign roles']))
        ->put(route('users.roles.update', $user), ['roles' => []])
        ->assertSessionHasNoErrors();

    expectWebChannelLog('User roles synced');
});

it('logs nothing when the write is refused', function () {
    $role = protectedRole();

    $this->actingAs(userWithPermissions(['manage roles resource']))
        ->delete(route('roles.destroy', $role))
        ->assertSessionHasErrors('role');

    Log::shouldNotHaveReceived('info');
});
