<?php

namespace App\Actions\Settings;

use App\Models\User;

class UpdatePasswordAction
{
    public function handle(User $actor, string $password): void
    {
        $actor->update(['password' => $password]);
    }
}
