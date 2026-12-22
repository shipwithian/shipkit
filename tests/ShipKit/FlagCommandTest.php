<?php

use App\Support\Eloquent\GuardedModelMap;
use App\Support\Flags\Flags;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Laravel\Pennant\Feature;
use Tests\ShipKit\Fixtures\Flags\NewCheckout;
use Tests\ShipKit\Fixtures\Flags\WeeklyDigest;

uses(TestCase::class, RefreshDatabase::class);

require_once __DIR__.'/Fixtures/Flags/NewCheckout.php';
require_once __DIR__.'/Fixtures/Flags/WeeklyDigest.php';

/**
 * A user of the application's mapped user model.
 */
function flagUser(): mixed
{
    $model = app(GuardedModelMap::class)->user();

    return $model::factory()->create();
}

beforeEach(function () {
    config(['pennant.default' => 'database']);
    app()->instance(Flags::class, new Flags(__DIR__.'/Fixtures/Flags', 'Tests\ShipKit\Fixtures\Flags'));
});

it('starts every flag off', function () {
    expect(Feature::for(flagUser())->active(NewCheckout::class))->toBeFalse()
        ->and(Feature::globally()->active(NewCheckout::class))->toBeFalse();
});

it('switches a flag on for everyone, users already checked and users checked later alike', function () {
    $checkedBefore = flagUser();
    expect(Feature::for($checkedBefore)->active(NewCheckout::class))->toBeFalse();

    $this->artisan('shipkit:flag new-checkout on')
        ->expectsOutputToContain('new-checkout is on for everyone')
        ->assertSuccessful();
    Feature::flushCache();

    expect(Feature::for($checkedBefore)->active(NewCheckout::class))->toBeTrue()
        ->and(Feature::for(flagUser())->active(NewCheckout::class))->toBeTrue()
        ->and(Feature::for(null)->active(NewCheckout::class))->toBeTrue()
        ->and(Feature::for(flagUser())->active(WeeklyDigest::class))->toBeFalse();

    $this->artisan('shipkit:flag NewCheckout off')->assertSuccessful();
    Feature::flushCache();

    expect(Feature::for($checkedBefore)->active(NewCheckout::class))->toBeFalse()
        ->and(Feature::for(flagUser())->active(NewCheckout::class))->toBeFalse();
});

it('switches a flag for one user only', function () {
    $tester = flagUser();
    $someoneElse = flagUser();

    $this->artisan("shipkit:flag new-checkout on --user={$tester->getKey()}")
        ->expectsOutputToContain("new-checkout is on for user {$tester->getKey()}")
        ->assertSuccessful();
    Feature::flushCache();

    expect(Feature::for($tester)->active(NewCheckout::class))->toBeTrue()
        ->and(Feature::for($someoneElse)->active(NewCheckout::class))->toBeFalse();
});

it('names the flags it knows when the flag does not exist', function () {
    $this->artisan('shipkit:flag new-chekout on')
        ->expectsOutputToContain('The flags are: new-checkout, weekly-digest')
        ->assertFailed();
});

it('refuses an unknown state or user', function (string $arguments, string $message) {
    $this->artisan("shipkit:flag new-checkout {$arguments}")
        ->expectsOutputToContain($message)
        ->assertFailed();
})->with([
    'a state' => ['maybe', 'The state is on or off'],
    'an unknown user' => ['on --user=00000000-0000-7000-8000-000000000000', 'There is no user with id 00000000-0000-7000-8000-000000000000'],
    'a user id that is not a UUID' => ['on --user=1', 'There is no user with id 1'],
]);

it('reports each flag as on or off for the shared props, keyed by name', function () {
    $user = flagUser();
    Feature::for($user)->activate(NewCheckout::class);

    expect(app(Flags::class)->activeFor($user))->toBe(['new-checkout' => true, 'weekly-digest' => false])
        ->and(app(Flags::class)->activeFor(null))->toBe(['new-checkout' => false, 'weekly-digest' => false]);
});

it('switches every flag on for a test run of the switched-on paths', function () {
    app(Flags::class)->switchAllOn();

    expect(app(Flags::class)->activeFor(flagUser()))->toBe(['new-checkout' => true, 'weekly-digest' => true]);
});
