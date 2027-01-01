<?php

/**
 * The pages of the signed-in user's own settings.
 */
return [
    'settings/profile' => fn (): string => pageAs(route('profile.edit')),
    'settings/security' => function (): string {
        test()->withSession(['auth.password_confirmed_at' => time()]);

        return pageAs(route('security.edit'));
    },
    'settings/appearance' => fn (): string => pageAs(route('appearance.edit')),
    'settings/ai-assistants' => fn (): string => pageAs(route('ai-assistants.edit')),
];
