<?php

namespace App\Actions\Settings;

use App\Models\User;
use App\Support\Channel;
use Illuminate\Support\Arr;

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

        $channel->logInfo('Profile updated', [
            'user_id' => $actor->id,
            'changed' => array_keys(Arr::except($actor->getChanges(), ['updated_at'])),
        ]);

        return $actor;
    }
}
