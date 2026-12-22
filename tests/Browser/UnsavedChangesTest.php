<?php

use App\Models\Role;
use App\Models\User;

/**
 * JavaScript that answers the browser's confirm and counts how often it was asked.
 */
function answerConfirm(bool $answer): string
{
    return 'window.asked = 0; window.confirm = () => { window.asked++; return '.($answer ? 'true' : 'false').'; }; true';
}

it('asks before Escape discards what was typed in a dialog', function () {
    $this->actingAs(protectedUser());

    $page = visit(route('roles.index'))
        ->press('New role')
        ->fill('#new-role-name', 'editor')
        ->assertButtonEnabled('role=button[name="Create role"]');

    $page->script(answerConfirm(false));
    $page->keys('#new-role-name', 'Escape')
        ->assertScript('window.asked', 1)
        ->assertValue('#new-role-name', 'editor');

    $page->script(answerConfirm(true));
    $page->press('Cancel')
        ->assertNotPresent('[role="dialog"]')
        ->assertScript('window.asked', 1);
});

it('asks when Escape comes right after the first change', function () {
    $this->actingAs(protectedUser());

    $page = visit(route('roles.index'))->press('New role');
    $page->script(answerConfirm(false));

    // Escape is pressed in the first task after React shows the change.
    $page->script(<<<'JS'
        new Promise((resolve) => {
            const field = document.querySelector('#new-role-name');
            const submit = field.form.querySelector('button:not([type="button"])');
            new MutationObserver((_, observer) => {
                observer.disconnect();
                field.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }));
                resolve(true);
            }).observe(submit, { attributeFilter: ['disabled'] });
            Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set.call(field, 'e');
            field.dispatchEvent(new Event('input', { bubbles: true }));
        })
        JS);

    $page->assertScript('window.asked', 1)
        ->assertValue('#new-role-name', 'e');
});

it('closes an unchanged dialog, and a saved one, without asking', function () {
    $this->actingAs(protectedUser());

    $page = visit(route('roles.index'));
    $page->script(answerConfirm(false));

    $page->press('New role')
        ->keys('#new-role-name', 'Escape')
        ->assertNotPresent('[role="dialog"]')
        ->press('New role')
        ->fill('#new-role-name', 'editor')
        ->click('role=button[name="Create role"]')
        ->assertNotPresent('[role="dialog"]')
        ->assertSee('editor')
        ->assertScript('window.asked', 0);

    expect(Role::query()->where('name', 'editor')->exists())->toBeTrue();
});

it('asks before a link leaves a changed page, until the changes are saved', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $page = visit(route('profile.edit'))->fill('#name', 'Ada Lovelace')
        ->assertButtonEnabled('Save');
    $page->script(answerConfirm(false));

    $page->click('role=link[name="Appearance"]')
        ->assertScript('window.asked', 1)
        ->assertPathIs('/settings/profile')
        ->assertValue('#name', 'Ada Lovelace')
        ->press('Save')
        ->assertButtonDisabled('Save')
        ->click('role=link[name="Appearance"]')
        ->assertPathIs('/settings/appearance')
        ->assertScript('window.asked', 1);

    expect($user->refresh()->name)->toBe('Ada Lovelace');
});
