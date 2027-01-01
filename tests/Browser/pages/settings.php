<?php

use App\Models\User;

/**
 * The pages of the signed-in user's own settings.
 */
return [
    'settings/profile' => fn (): string => pageAs(User::factory()->create(), route('profile.edit')),
    'settings/security' => function (): string {
        test()->withSession(['auth.password_confirmed_at' => time()]);

        return pageAs(User::factory()->create(), route('security.edit'));
    },
    'settings/appearance' => fn (): string => pageAs(User::factory()->create(), route('appearance.edit')),
    'settings/ai-assistants' => fn (): string => pageAs(User::factory()->create(), route('ai-assistants.edit')),
];
