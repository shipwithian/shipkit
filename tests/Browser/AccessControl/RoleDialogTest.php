<?php

use App\Models\Role;

it('creates a role from the dialog and closes it', function () {
    $this->actingAs(protectedUser());

    visit(route('roles.index'))
        ->press('New role')
        ->assertPresent('#new-role-name:focus')
        ->fill('#new-role-name', 'editor')
        ->click('role=button[name="Create role"]')
        ->assertNotPresent('[role="dialog"]')
        ->assertSee('editor')
        ->assertNoSmoke();

    expect(Role::query()->where('name', 'editor')->exists())->toBeTrue();
});

it('keeps the dialog open and focuses the name when the role already exists', function () {
    Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $this->actingAs(protectedUser());

    visit(route('roles.index'))
        ->press('New role')
        ->fill('#new-role-name', 'editor')
        ->click('role=button[name="Create role"]')
        ->assertSeeIn('[role="dialog"]', 'The name has already been taken.')
        ->assertPresent('#new-role-name[aria-invalid="true"]:focus');
});
