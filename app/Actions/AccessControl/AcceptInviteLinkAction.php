<?php

namespace App\Actions\AccessControl;

use App\Exceptions\InviteLinkCannotBeUsed;
use App\Models\InviteLink;
use App\Models\User;
use App\Support\Channel;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

class AcceptInviteLinkAction
{
    /**
     * Create a new user account from an active invite link, locking the link row so concurrent
     * sign-ups cannot exceed its usage limit, then send the standard verification email. No actor is
     * signed in, so the role is attached here: whoever created the link was checked for it then.
     *
     * @throws InviteLinkCannotBeUsed
     */
    public function handle(string $token, string $name, string $email, string $password, Channel $channel): User
    {
        [$user, $inviteLink] = DB::transaction(function () use ($token, $name, $email, $password): array {
            $inviteLink = InviteLink::query()
                ->where('token_hash', InviteLink::hashToken($token))
                ->lockForUpdate()
                ->first();

            if (! $inviteLink instanceof InviteLink || ! $inviteLink->isActive()) {
                throw new InviteLinkCannotBeUsed;
            }

            $inviteLink->uses_count++;
            $inviteLink->save();

            $user = User::query()->create([
                'name' => $name,
                'email' => Str::lower($email),
                'password' => $password,
            ]);

            $user->roles()->sync([$inviteLink->role_id]);
            $user->unsetRelation('roles');
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            return [$user, $inviteLink];
        });

        event(new Registered($user));

        $channel->logInfo('Invite link accepted', [
            'user_id' => $user->id,
            'invite_link_id' => $inviteLink->id,
            'role_id' => $inviteLink->role_id,
        ]);

        return $user;
    }
}
