<?php

use App\Http\Props\ErrorProps;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

it('shows the error page for a page that does not exist', function () {
    $this->get('/this-page-does-not-exist')
        ->assertNotFound()
        ->assertHeader('Content-Type', 'text/html; charset=utf-8')
        ->assertInertia(fn (Assert $page) => $page
            ->component('errors/show')
            ->where('status', 404)
            ->where('title', 'Page not found')
            ->where('app_name', config('app.name'))
            ->where('can_retry', false));
});

it('shows the error page for a page the user may not open', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('roles.index'))
        ->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page
            ->component('errors/show')
            ->where('status', 403));
});

it('shows the error page for other web errors, offering a retry where it helps', function (int $status, bool $canRetry) {
    config(['app.debug' => false]);
    Route::get("/_test-error-{$status}", fn () => abort($status));

    $this->get("/_test-error-{$status}")
        ->assertStatus($status)
        ->assertInertia(fn (Assert $page) => $page
            ->component('errors/show')
            ->where('status', $status)
            ->where('can_retry', $canRetry));
})->with([
    '401' => [401, false],
    '500' => [500, true],
    '503' => [503, true],
]);

it('keeps Laravel\'s own 500 page in debug mode', function () {
    config(['app.debug' => true]);
    Route::get('/_test-error-debug', fn () => abort(500));

    $this->get('/_test-error-debug')
        ->assertInternalServerError()
        ->assertHeaderMissing('X-Inertia');
});

it('keeps JSON errors for the API', function () {
    $this->getJson('/api/v1/does-not-exist')
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/json');
});

it('keeps JSON errors for a web request that expects JSON', function () {
    $this->getJson('/this-page-does-not-exist')
        ->assertNotFound()
        ->assertJsonStructure(['message']);
});

it('sends an Inertia visit with an expired session back', function () {
    Route::middleware('web')->post('/_test-expired', fn () => abort(419));

    $this->from('/settings/profile')
        ->withHeader('X-Inertia', 'true')
        ->post('/_test-expired')
        ->assertRedirect('/settings/profile');
});

it('renders the plain fallback with the same actions as the page', function () {
    $html = view('errors.fallback', ErrorProps::forStatus(503)->toViewData())->render();

    expect($html)->toContain('Back in a moment')
        ->toContain('Try again')
        ->toContain('Back to '.config('app.name'))
        ->toContain('Go back');

    expect(view('errors.fallback', ErrorProps::forStatus(404)->toViewData())->render())
        ->not->toContain('Try again');
});
