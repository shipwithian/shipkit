<?php

namespace App\Queries\Settings;

use App\Models\Passkey;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class PasskeyListQuery
{
    /**
     * @return Collection<int, Passkey>
     */
    public function handle(User $actor): Collection
    {
        /** @var Collection<int, Passkey> */
        return $actor->passkeys()
            ->select(['id', 'name', 'credential', 'created_at', 'last_used_at'])
            ->latest()
            ->get();
    }
}
