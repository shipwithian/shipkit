<?php

use App\Models\Permission;
use App\Models\Role;

it('clears a search that hides every row', function (string $route, string $row) {
    $admin = protectedUser();
    $admin->givePermissionTo(Permission::findOrCreate('manage users resource', 'web'));
    $this->actingAs($admin);
    Role::create(['name' => 'editor', 'guard_name' => 'web']);
    Permission::create(['name' => 'publish posts', 'guard_name' => 'web']);

    visit(route($route, ['search' => 'matches-nothing']))
        ->assertValue('role=searchbox', 'matches-nothing')
        ->click('role=button[name="Clear filters"]')
        ->assertPresent("role=cell[name=\"{$row}\"]")
        ->assertValue('role=searchbox', '')
        ->assertNotPresent('role=button[name="Clear filters"]')
        ->assertScript('window.location.search', '');
})->with([
    'roles' => ['roles.index', 'editor'],
    'permissions' => ['permissions.index', 'publish posts'],
]);

it('clears the search and the role of the users list together', function () {
    $admin = protectedUser();
    $admin->givePermissionTo(Permission::findOrCreate('manage users resource', 'web'));
    $this->actingAs($admin);
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);

    visit(route('users.index', ['search' => 'matches-nothing', 'role' => $role->id]))
        ->click('role=button[name="Clear filters"]')
        ->assertPresent('role=cell[name=/'.preg_quote($admin->email, '/').'/]')
        ->assertSeeIn('role=combobox[name="All roles"]', 'All roles')
        ->assertScript('window.location.search', '');
});
