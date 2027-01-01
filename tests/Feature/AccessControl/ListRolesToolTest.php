<?php

use App\Enums\SystemPermission;
use App\Mcp\Servers\AppServer;
use App\Mcp\Tools\AccessControl\ListRolesTool;
use App\Models\Role;
use App\Models\User;

it('tells the AI client clearly when the user may not view roles', function () {
    AppServer::actingAs(User::factory()->create())->tool(ListRolesTool::class)
        ->assertHasErrors(['This action is unauthorized.']);
});

it('lists the roles with exactly the listed fields', function () {
    $user = userWithPermissions([SystemPermission::ManageRolesResource->value]);

    AppServer::actingAs($user)->tool(ListRolesTool::class)
        ->assertOk()
        ->assertExactStructuredContentStructure([
            'roles' => ['*' => ['id', 'name', 'is_protected', 'permissions_count', 'users_count']],
            'pagination' => ['current_page', 'last_page', 'total'],
        ])
        ->assertStructuredContentFragment(['name' => 'super-admin', 'is_protected' => true, 'users_count' => 1]);
});

it('lists the roles a page at a time', function () {
    $user = userWithPermissions([SystemPermission::ManageRolesResource->value]);
    $total = Role::query()->count() + 30;

    Role::factory()->count(30)->create();

    AppServer::actingAs($user)->tool(ListRolesTool::class, ['page' => 2])
        ->assertOk()
        ->assertStructuredContentFragment(['current_page' => 2, 'last_page' => 2, 'total' => $total]);
});

it('tells the AI client how to ask for a page it cannot read', function () {
    $user = userWithPermissions([SystemPermission::ManageRolesResource->value]);

    AppServer::actingAs($user)->tool(ListRolesTool::class, ['page' => 0])
        ->assertHasErrors(['Send page as a whole number from 1']);
});

it('finds roles by name, as the search on the roles page does', function () {
    $user = userWithPermissions([SystemPermission::ManageRolesResource->value]);
    Role::factory()->create(['name' => 'Night Auditor']);
    Role::factory()->create(['name' => 'Barista']);

    AppServer::actingAs($user)->tool(ListRolesTool::class, ['search' => ' audit '])
        ->assertOk()
        ->assertStructuredContentFragment(['name' => 'Night Auditor'])
        ->assertStructuredContentFragment(['total' => 1])
        ->assertDontSee('Barista');
});
