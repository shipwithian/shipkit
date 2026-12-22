<?php

use App\Models\User;

/*
 * Turning two-factor off and replacing the recovery codes happen on one click, so the page asks
 * first. Only a browser shows that nothing is sent before the answer.
 */

beforeEach(function () {
    $this->user = User::factory()->withTwoFactor()->create();
    $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time()]);
});

it('keeps two-factor on when disabling it is cancelled', function () {
    $page = visit(route('security.edit'))
        ->click('role=button[name="Disable 2FA"]')
        ->assertPresent('role=dialog[name="Disable two-factor authentication?"]');

    waitForAnimations($page);
    $page->assertNoAccessibilityIssues()
        ->click('role=dialog >> role=button[name="Cancel"]')
        ->assertNotPresent('role=dialog')
        ->assertPresent('role=button[name="Disable 2FA"]');

    expect($this->user->refresh()->two_factor_secret)->not->toBeNull();
});

it('disables two-factor once it is confirmed', function () {
    visit(route('security.edit'))
        ->click('role=button[name="Disable 2FA"]')
        ->click('role=dialog >> role=button[name="Disable 2FA"]')
        ->assertPresent('role=button[name="Enable 2FA"]')
        ->assertNotPresent('role=dialog');

    expect($this->user->refresh()->two_factor_secret)->toBeNull();
});

it('keeps the recovery codes when regenerating them is cancelled', function () {
    $page = visit(route('security.edit'))
        ->click('role=button[name="View recovery codes"]')
        ->click('role=button[name="Regenerate codes"]')
        ->assertPresent('role=dialog[name="Regenerate recovery codes?"]');

    waitForAnimations($page);
    $page->assertNoAccessibilityIssues()
        ->click('role=dialog >> role=button[name="Cancel"]')
        ->assertNotPresent('role=dialog')
        ->assertSee('recovery-code-1');

    expect($this->user->refresh()->recoveryCodes())->toBe(['recovery-code-1']);
});

it('shows the new recovery codes once regenerating them is confirmed', function () {
    $page = visit(route('security.edit'))
        ->click('role=button[name="View recovery codes"]')
        ->click('role=button[name="Regenerate codes"]')
        ->click('role=dialog >> role=button[name="Regenerate codes"]')
        ->assertNotPresent('role=dialog')
        ->assertDontSee('recovery-code-1');

    $codes = $this->user->refresh()->recoveryCodes();

    expect($codes)->toHaveCount(8);
    $page->assertSee($codes[0])->assertSee($codes[7]);
});

it('covers the old recovery codes until the new ones have loaded', function () {
    $page = visit(route('security.edit'))->click('role=button[name="View recovery codes"]')->assertSee('recovery-code-1');

    // Hold back the request for the new codes until the test lets it go.
    $page->script(<<<'JS'
        (() => {
            const { open, send } = XMLHttpRequest.prototype;
            XMLHttpRequest.prototype.open = function (method, url, ...rest) {
                this.loadsCodes = method.toUpperCase() === 'GET' && String(url).includes('two-factor-recovery-codes');
                return open.call(this, method, url, ...rest);
            };
            XMLHttpRequest.prototype.send = function (body) {
                if (this.loadsCodes) {
                    window.loadCodes = () => send.call(this, body);
                } else {
                    send.call(this, body);
                }
            };
        })()
        JS);

    $page->click('role=button[name="Regenerate codes"]')
        ->click('role=dialog >> role=button[name="Regenerate codes"]')
        ->assertScript('typeof window.loadCodes', 'function');

    // A dialog that is closing stays on the page until it has faded out.
    waitForAnimations($page);
    $page->assertPresent('role=dialog');
    $page->script('window.loadCodes()');
    $page->assertNotPresent('role=dialog')->assertDontSee('recovery-code-1');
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
