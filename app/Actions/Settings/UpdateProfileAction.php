<?php

namespace App\Actions\Settings;

use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use ShipKit\Core\Channel;

class UpdateProfileAction
{
    /**
     * Update the user's own profile and log where the change came from.
     *
     * @param  array{name: string, email: string}  $attributes
     */
    public function handle(User $actor, array $attributes, Channel $channel): User
    {
        $actor->fill($attributes);

        if ($actor->isDirty('email')) {
            $actor->email_verified_at = null;
        }

        $actor->save();

        Log::info("Profile updated via {$channel->label()}.", [
            'user_id' => $actor->id,
            'channel' => $channel->toContext(),
            'changed' => array_keys(Arr::except($actor->getChanges(), ['updated_at'])),
        ]);

        return $actor;
    }
}
