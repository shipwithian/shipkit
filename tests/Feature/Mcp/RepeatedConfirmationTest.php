<?php

use App\Enums\SystemPermission;
use App\Mcp\Servers\AppServer;
use App\Mcp\Tools\AccessControl\DeleteRoleTool;
use App\Mcp\Tools\AccessControl\SyncRolePermissionsTool;
use App\Models\Role;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

const NO_SUCH_ROLE = 'No role with that id was found. Call list_roles to see available role ids.';

beforeEach(function () {
    $this->admin = userWithPermissions([SystemPermission::ManageRolesResource->value, SystemPermission::AssignPermissions->value]);
    $this->role = Role::factory()->create(['name' => 'temp-role']);
    $this->arguments = ['role_id' => $this->role->id];
    $this->token = confirmationTokenFrom(AppServer::actingAs($this->admin)->tool(DeleteRoleTool::class, $this->arguments));
    $this->confirmed = [...$this->arguments, 'confirmation_token' => $this->token];

    AppServer::actingAs($this->admin)->tool(DeleteRoleTool::class, $this->confirmed)->assertOk();
});

it('returns the first result when the confirmed call is repeated after the record is gone', function () {
    AppServer::actingAs($this->admin)->tool(DeleteRoleTool::class, $this->confirmed)
        ->assertOk()
        ->assertExactStructuredContent([
            'confirmed' => true,
            'deleted_role_id' => $this->role->id,
            'deleted_role_name' => 'temp-role',
        ]);
});

it('does not repeat the result to another user', function () {
    AppServer::actingAs(userWithPermissions([SystemPermission::ManageRolesResource->value]))
        ->tool(DeleteRoleTool::class, $this->confirmed)
        ->assertHasErrors([NO_SUCH_ROLE]);
});

it('does not repeat the result for other arguments', function () {
    AppServer::actingAs($this->admin)
        ->tool(DeleteRoleTool::class, [...$this->confirmed, 'role_id' => '00000000-0000-7000-8000-000000000000'])
        ->assertHasErrors([NO_SUCH_ROLE]);
});

it('does not repeat the result to another tool', function () {
    AppServer::actingAs($this->admin)->tool(SyncRolePermissionsTool::class, $this->confirmed)
        ->assertHasErrors()
        ->assertDontSee('deleted_role_id');
});

it('does not repeat the result once the token has expired', function () {
    $this->travel(11)->minutes();

    AppServer::actingAs($this->admin)->tool(DeleteRoleTool::class, $this->confirmed)
        ->assertHasErrors([NO_SUCH_ROLE]);
});

it('does not repeat the result to a user who is no longer verified', function () {
    $this->admin->forceFill(['email_verified_at' => null])->save();

    AppServer::actingAs($this->admin)->tool(DeleteRoleTool::class, $this->confirmed)
        ->assertHasErrors()
        ->assertDontSee('deleted_role_id');
});

it('waits for the first call before answering a repeat', function () {
    config(['mcp.confirmation_lock_wait_seconds' => 0]);
    $nonce = json_decode(Crypt::decryptString($this->token), true)['nonce'];
    Cache::lock("mcp-confirmation:{$nonce}:lock", 60)->get();

    AppServer::actingAs($this->admin)->tool(DeleteRoleTool::class, $this->confirmed)
        ->assertHasErrors(['This action is still being processed. Call again in a moment with the same confirmation_token.']);
});
