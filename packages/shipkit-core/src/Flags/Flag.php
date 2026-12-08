<?php

namespace ShipKit\Core\Flags;

use Laravel\Pennant\Feature;
use Laravel\Pennant\GlobalScope;

/**
 * A switch for work that is merged but not ready for everyone: one class per flag in
 * `app/Flags`, extending this one. A flag is off until `php artisan shipkit:flag {name} on`
 * switches it on for everyone, or `--user` switches it on for one user.
 *
 * Pennant stores each user's value the first time it is checked, and switching a flag for
 * everyone only rewrites stored values, so the value for a user checked later comes from the
 * flag's global state rather than a fixed default. A subclass may widen it, such as
 * `$user->isInternal() || parent::resolve($user)`, and should keep `parent::resolve()` as the fallback.
 */
abstract class Flag
{
    public function resolve(mixed $scope): bool
    {
        if ($scope instanceof GlobalScope) {
            return false;
        }

        return Feature::globally()->active(static::class);
    }
}
