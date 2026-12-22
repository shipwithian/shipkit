<?php

use App\Models\InviteLink;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;

/**
 * How many pixels of the open settings tab are past the edge of the tabs. Browsers scroll by whole
 * pixels, so up to half a pixel can be, which nobody sees.
 */
const HIDDEN_TAB_PIXELS = <<<'JS'
    (() => {
        const nav = document.querySelector('nav[aria-label="Settings"]').getBoundingClientRect();
        const tab = document.querySelector('nav[aria-label="Settings"] [aria-current="page"]').getBoundingClientRect();

        return Math.max(0, nav.left - tab.left, tab.right - nav.right);
    })()
    JS;

it('shows the open settings tab without sliding the tabs', function (string $route, string $tab) {
    $this->actingAs(protectedUser());

    $page = visit(route($route))->on()->mobile()
        ->assertSeeIn('nav[aria-label="Settings"] [aria-current="page"]', $tab);

    expect($page->script(HIDDEN_TAB_PIXELS))->toBeLessThan(1);
})->with([
    'the first' => ['profile.edit', 'Profile'],
    'a middle one' => ['roles.index', 'Roles'],
    'the last' => ['permissions.index', 'Permissions'],
]);

it('keeps the open settings tab in view when the web font arrives late and widens the tabs', function () {
    $this->actingAs(protectedUser());

    $page = visit(route('permissions.index'))->on()->mobile()
        ->assertPresent('nav[aria-label="Settings"] [aria-current="page"]');

    $page->script(<<<'JS'
        (async () => {
            await document.fonts.ready;
            document.querySelectorAll('nav[aria-label="Settings"] a').forEach((tab) => { tab.style.letterSpacing = '2px'; });
            await new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));
        })()
        JS);

    expect($page->script(HIDDEN_TAB_PIXELS))->toBeLessThan(1);
});

it('keeps the actions of every table row on the screen', function (string $route, string $button) {
    $admin = protectedUser();
    $admin->givePermissionTo(Permission::findOrCreate('manage users resource', 'web'));
    $this->actingAs($admin);
    Role::create(['name' => 'customer support lead', 'guard_name' => 'web']);
    Permission::create(['name' => 'manage customer support tickets', 'guard_name' => 'web']);
    User::factory()->create(['name' => 'Ana Cruz', 'email' => 'ana.cruz.with.a.long.address@example.com']);
    InviteLink::factory()->create(['label' => 'Spring intake for the support team']);

    visit(route($route))->on()->mobile()
        ->assertPresent("[aria-label^=\"{$button}\"]")
        ->assertScript(<<<'JS'
            [...document.querySelectorAll('td:last-child :is(a, button)')]
                .filter((control) => {
                    const box = control.getBoundingClientRect();
                    const table = control.closest('[data-slot="table-container"]').getBoundingClientRect();

                    return box.left < table.left || box.right > table.right;
                })
                .map((control) => control.getAttribute('aria-label'))
                .join(', ')
            JS, '')
        ->assertNoAccessibilityIssues();
})->with([
    'roles' => ['roles.index', 'Delete customer support lead'],
    'permissions' => ['permissions.index', 'Delete manage customer support tickets'],
    'users' => ['users.index', 'Manage roles for Ana Cruz'],
    'invite links' => ['users.index', 'Revoke Spring intake'],
]);
