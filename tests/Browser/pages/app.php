<?php

use App\Models\User;

/**
 * The pages that belong to no single feature.
 */
return [
    'welcome' => fn (): string => route('home'),
    'dashboard' => fn (): string => pageAs(User::factory()->create(), route('dashboard')),
    'errors/show' => fn (): string => url('/no-such-page'),
];
