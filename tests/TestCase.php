<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    /**
     * Tests assert on Inertia props, not rendered assets, so they must not depend on a built Vite manifest.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->ensurePassportKeysExist();
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }

    /**
     * Create Passport's keys when the checkout has none. One process at a time: parallel tests
     * would otherwise overwrite each other's keys, and refuse tokens signed with the earlier ones.
     */
    private function ensurePassportKeysExist(): void
    {
        if (config('passport.private_key') !== null) {
            return;
        }

        $lock = fopen(storage_path('framework/testing/passport-keys.lock'), 'c');
        flock($lock, LOCK_EX);

        try {
            if (! is_file(storage_path('oauth-private.key'))) {
                Artisan::call('passport:keys', ['--no-interaction' => true]);
            }
        } finally {
            fclose($lock);
        }
    }
}
