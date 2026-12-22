<?php

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Inertia\Inertia;
use Inertia\Response;
use Pest\Browser\Api\AwaitableWebpage;
use Pest\Browser\Api\PendingAwaitablePage;

/**
 * No page of the app has a form long enough for a draft yet, so these tests open a page of their
 * own from tests/Browser/fixtures, which only `composer test:browser` builds.
 */
beforeEach(function () {
    View::addNamespace('fixtures', __DIR__.'/fixtures');

    Route::middleware('web')->group(function (): void {
        Route::get('/form-draft', function (): Response {
            Inertia::setRootView('fixtures::form-draft');

            return Inertia::render('fixtures/form-draft');
        });

        Route::post('/form-draft', function (Request $request): RedirectResponse {
            $request->validate(['customer' => ['required', 'max:20']]);

            return redirect('/form-draft');
        });

        Route::post('/form-draft/other', fn (): RedirectResponse => redirect('/form-draft?saved=other'));
    });
});

const FORM_DRAFT_KEY = 'draft:guest:new-order';

/**
 * The order form with every kind of field answered.
 */
function answeredOrder(): AwaitableWebpage|PendingAwaitablePage
{
    return visit('/form-draft')
        ->press('New order')
        ->fill('#customer', 'Ada Lovelace')
        ->fill('#notes', "First line\nSecond line")
        ->click('#size')
        ->click('role=option[name="Large"]')
        ->click('#gift')
        ->fill('#password', 'secret-words')
        ->assertSee('Your draft is saved on this device.');
}

it('brings back every answer but the password after a refresh', function () {
    answeredOrder()
        ->refresh()
        ->press('New order')
        ->assertValue('#customer', 'Ada Lovelace')
        ->assertValue('#notes', "First line\nSecond line")
        ->assertSeeIn('#size', 'Large')
        ->assertAttribute('#gift', 'data-state', 'checked')
        ->assertValue('#password', '')
        ->assertButtonEnabled('Create order')
        ->assertScript("localStorage.getItem('".FORM_DRAFT_KEY."').includes('secret-words')", false)
        ->assertNoSmoke();
});

it('closes the dialog without asking, because the draft is kept', function () {
    $page = answeredOrder();
    $page->script('window.asked = 0; window.confirm = () => { window.asked++; return false; }; true');

    $page->press('Cancel')
        ->assertNotPresent('[role="dialog"]')
        ->assertScript('window.asked', 0)
        ->press('New order')
        ->assertValue('#customer', 'Ada Lovelace');
});

it('forgets the draft once the form is saved', function () {
    answeredOrder()
        ->click('role=button[name="Create order"]')
        ->assertNotPresent('[role="dialog"]')
        ->assertScript("localStorage.getItem('".FORM_DRAFT_KEY."')", null)
        ->press('New order')
        ->assertValue('#customer', '');
});

it('keeps the draft when another form is saved after a submit that was stopped', function () {
    $page = answeredOrder();
    $page->script("(() => {
        const form = document.querySelector('[role=\"dialog\"] form');
        form.parentElement.addEventListener('submit', (event) => {
            event.preventDefault();
            event.stopPropagation();
        }, { once: true });
        form.requestSubmit();
        return true;
    })()");

    $page->press('Cancel')
        ->assertNotPresent('[role="dialog"]')
        ->press('Save another form')
        ->assertQueryStringHas('saved', 'other')
        ->press('New order')
        ->assertValue('#customer', 'Ada Lovelace');
});

it('keeps the draft when the server refuses the form', function () {
    answeredOrder()
        ->fill('#customer', 'A name that is far too long to accept')
        ->click('role=button[name="Create order"]')
        ->assertSee('must not be greater than 20 characters')
        ->refresh()
        ->press('New order')
        ->assertValue('#customer', 'A name that is far too long to accept');
});

it('puts the form back as it was with Start over, once confirmed', function () {
    $page = answeredOrder()->refresh()->press('New order')->assertValue('#customer', 'Ada Lovelace');

    $page->script('window.confirm = () => false; true');
    $page->press('Start over')->assertValue('#customer', 'Ada Lovelace');

    $page->script('window.confirm = () => true; true');
    $page->press('Start over')
        ->assertValue('#customer', '')
        ->assertSeeIn('#size', 'Small')
        ->assertAttribute('#gift', 'data-state', 'unchecked')
        ->assertDontSee('Start over')
        ->assertPresent('role=button[name="Create order"][disabled]')
        ->assertScript("localStorage.getItem('".FORM_DRAFT_KEY."')", null);
});

it('keeps a draft for seven days after the last edit', function (int $days, string $customer) {
    $page = answeredOrder();
    $page->script("(() => {
        const draft = JSON.parse(localStorage.getItem('".FORM_DRAFT_KEY."'));
        draft.savedAt = Date.now() - {$days} * 24 * 60 * 60 * 1000;
        localStorage.setItem('".FORM_DRAFT_KEY."', JSON.stringify(draft));
        return true;
    })()");

    $page->refresh()->press('New order')->assertValue('#customer', $customer);
})->with([
    'six days old' => [6, 'Ada Lovelace'],
    'eight days old' => [8, ''],
]);

it('works without a draft it cannot read', function (string $draft) {
    $page = visit('/form-draft');
    $page->script("localStorage.setItem('".FORM_DRAFT_KEY."', ".json_encode($draft).'); true');

    $page->press('New order')
        ->assertValue('#customer', '')
        ->fill('#customer', 'Ada Lovelace')
        ->assertButtonEnabled('Create order')
        ->assertNoSmoke();
})->with(['{broken', 'null', '{}', '{"savedAt":99999999999999,"values":{"customer":"text"}}']);

it('asks before closing when the browser blocks storage', function () {
    $page = visit('/form-draft');
    $page->script("Object.defineProperty(window, 'localStorage', { get() { throw new Error('blocked'); } });
        window.asked = 0; window.confirm = () => { window.asked++; return false; }; true");

    $page->press('New order')
        ->fill('#customer', 'Ada Lovelace')
        ->assertButtonEnabled('Create order')
        ->assertDontSee('saved on this device')
        ->press('Cancel')
        ->assertScript('window.asked', 1)
        ->assertValue('#customer', 'Ada Lovelace');
});

it('forgets every draft at sign-out', function () {
    $this->actingAs(User::factory()->create());

    $page = visit(route('dashboard'));
    $page->script("localStorage.setItem('".FORM_DRAFT_KEY."', '{}'); true");

    $page->click('@sidebar-menu-button')
        ->click('@logout-button')
        ->assertPathIs('/')
        ->assertScript("localStorage.getItem('".FORM_DRAFT_KEY."')", null);
});

it('keeps the heading and buttons of a long dialog on screen, and is accessible', function (string $theme) {
    $page = visit('/form-draft')->on()->mobile();
    $page = $theme === 'dark' ? $page->inDarkMode() : $page->inLightMode();

    $page->press('New order')
        ->fill('#customer', 'Ada Lovelace')
        ->assertSee('Your draft is saved on this device.')
        ->assertScript("(() => { const box = document.querySelector('[role=dialog]').getBoundingClientRect(); return box.top >= 0 && box.bottom <= innerHeight; })()", true);

    // Contrast measured while the dialog is still fading in is not the contrast people read.
    $page->script('Promise.all(document.getAnimations().map((animation) => animation.finished)).then(() => true)');
    $page->assertNoAccessibilityIssues();
})->with(['light', 'dark']);
