<?php

use App\Models\User;

/*
 * Turning two-factor off and replacing the recovery codes happen on one click, so the page asks
 * first. Only a browser shows that nothing is sent before the answer.
 */

const DIALOG_HAS_FADED_IN = 'Promise.all(document.getAnimations().map((animation) => animation.finished)).then(() => true)';

beforeEach(function () {
    $this->user = User::factory()->withTwoFactor()->create();
    $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time()]);
});

it('keeps two-factor on when disabling it is cancelled', function () {
    $page = visit(route('security.edit'))
        ->click('role=button[name="Disable 2FA"]')
        ->assertSeeIn('[role="dialog"]', 'Disable two-factor authentication?');

    // Contrast measured while the dialog is still fading in is not the contrast people read.
    $page->script(DIALOG_HAS_FADED_IN);
    $page->assertNoAccessibilityIssues()
        ->click('role=dialog >> role=button[name="Cancel"]')
        ->assertNotPresent('[role="dialog"]')
        ->assertPresent('role=button[name="Disable 2FA"]');

    expect($this->user->refresh()->two_factor_secret)->not->toBeNull();
});

it('disables two-factor once it is confirmed', function () {
    visit(route('security.edit'))
        ->click('role=button[name="Disable 2FA"]')
        ->click('role=dialog >> role=button[name="Disable 2FA"]')
        ->assertPresent('role=button[name="Enable 2FA"]')
        ->assertNotPresent('[role="dialog"]');

    expect($this->user->refresh()->two_factor_secret)->toBeNull();
});

it('keeps the recovery codes when regenerating them is cancelled', function () {
    $page = visit(route('security.edit'))
        ->click('role=button[name="View recovery codes"]')
        ->click('role=button[name="Regenerate codes"]')
        ->assertSeeIn('[role="dialog"]', 'Regenerate recovery codes?');

    // Contrast measured while the dialog is still fading in is not the contrast people read.
    $page->script(DIALOG_HAS_FADED_IN);
    $page->assertNoAccessibilityIssues()
        ->click('role=dialog >> role=button[name="Cancel"]')
        ->assertNotPresent('[role="dialog"]')
        ->assertSee('recovery-code-1');

    expect($this->user->refresh()->recoveryCodes())->toBe(['recovery-code-1']);
});

it('shows the new recovery codes once regenerating them is confirmed', function () {
    $page = visit(route('security.edit'))
        ->click('role=button[name="View recovery codes"]')
        ->click('role=button[name="Regenerate codes"]')
        ->click('role=dialog >> role=button[name="Regenerate codes"]')
        ->assertNotPresent('[role="dialog"]')
        ->assertDontSee('recovery-code-1');

    $codes = $this->user->refresh()->recoveryCodes();

    expect($codes)->toHaveCount(8);
    $page->assertSee($codes[0])->assertSee($codes[7]);
});

it('copies every recovery code, one on each line', function () {
    $this->user->forceFill(['two_factor_recovery_codes' => encrypt(json_encode(['first-code', 'second-code']))])->save();

    $page = visit(route('security.edit'));
    $page->script("Object.defineProperty(navigator, 'clipboard', { configurable: true, value: { writeText: async (text) => { window.copied = text; } } })");

    $page->click('role=button[name="View recovery codes"]')
        ->click('role=button[name="Copy codes"]')
        ->assertPresent('role=button[name="Copied"]')
        ->assertScript('window.copied', "first-code\nsecond-code");
});
