<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Route;
use Laravel\Pennant\Feature;
use Laravel\Pennant\Middleware\EnsureFeaturesAreActive;
use ShipKit\Core\Flags\Flags;
use ShipKit\Core\GuardedModelMap;
use ShipKit\Core\Tests\Fixtures\Flags\NewCheckout;

uses(TestCase::class, RefreshDatabase::class);

require_once __DIR__.'/Fixtures/Flags/NewCheckout.php';
require_once __DIR__.'/Fixtures/Flags/WeeklyDigest.php';

beforeEach(function () {
    config(['pennant.default' => 'database']);
    app()->instance(Flags::class, new Flags(__DIR__.'/Fixtures/Flags', 'ShipKit\Core\Tests\Fixtures\Flags'));
    app(Flags::class)->discover();

    Route::get('/flag-route-test/checkout', fn (): string => 'the new checkout')
        ->middleware(EnsureFeaturesAreActive::using('new-checkout'));
});

it('hides a route behind an off flag as if it did not exist', function () {
    $user = app(GuardedModelMap::class)->user()::factory()->create();

    $this->actingAs($user)->get('/flag-route-test/checkout')->assertNotFound();
});

it('serves a route behind a flag that is on for the user', function () {
    $user = app(GuardedModelMap::class)->user()::factory()->create();
    Feature::for($user)->activate(NewCheckout::class);

    $this->actingAs($user)->get('/flag-route-test/checkout')->assertOk()->assertSee('the new checkout');
});
