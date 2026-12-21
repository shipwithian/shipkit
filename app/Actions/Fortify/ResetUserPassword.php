<?php

namespace App\Actions\Fortify;

use App\Actions\Auth\RevokeAllApiAccessAction;
use App\Concerns\PasswordValidationRules;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    public function __construct(private readonly RevokeAllApiAccessAction $revokeAllApiAccess) {}

    /**
     * Validate and reset the user's forgotten password, and revoke every personal access token and
     * connected app, so nothing stays connected after a suspected compromise. The reset link was
     * sent to the user's email address, so using it also verifies that address.
     *
     * @param  array<string, string>  $input
     */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, [
            'password' => $this->passwordRules(),
        ])->validate();

        $verifiesEmail = ! $user->hasVerifiedEmail();

        $user->forceFill([
            'password' => $input['password'],
            ...($verifiesEmail ? ['email_verified_at' => $user->freshTimestamp()] : []),
        ])->save();

        $this->revokeAllApiAccess->handle($user);

        if ($verifiesEmail) {
            DB::afterCommit(fn () => event(new Verified($user)));
        }
    }
}
