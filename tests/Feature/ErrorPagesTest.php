<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

it('shows the error page for a missing page and a forbidden one', function () {
    $this->get('/this-page-does-not-exist')
        ->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page
            ->component('errors/show')
            ->where('status', 404)
            ->where('title', 'Page not found')
            ->where('app_name', config('app.name')));

    $this->actingAs(User::factory()->create())
        ->get(route('roles.index'))
        ->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page
            ->component('errors/show')
            ->where('status', 403));
});

it('shows the error page for 401, 500 without debug, and 503', function (int $status) {
    config(['app.debug' => false]);
    Route::get("/_test-error-{$status}", fn () => abort($status));

    $this->get("/_test-error-{$status}")
        ->assertStatus($status)
        ->assertInertia(fn (Assert $page) => $page
            ->component('errors/show')
            ->where('status', $status));
})->with([401, 500, 503]);

it('keeps Laravel\'s own 500 page in debug mode', function () {
    config(['app.debug' => true]);
    Route::get('/_test-error-debug', fn () => abort(500));

    $this->get('/_test-error-debug')
        ->assertInternalServerError()
        ->assertHeaderMissing('X-Inertia');
});

it('keeps JSON errors for the API and JSON requests', function () {
    $this->getJson('/api/v1/does-not-exist')
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/json');

    $this->getJson('/this-page-does-not-exist')
        ->assertNotFound()
        ->assertJsonStructure(['message']);
});

it('sends an Inertia visit with an expired session back with a toast', function () {
    Route::middleware('web')->post('/_test-expired', fn () => abort(419));

    $this->from('/settings/profile')
        ->withHeader('X-Inertia', 'true')
        ->post('/_test-expired')
        ->assertRedirect('/settings/profile');
});
