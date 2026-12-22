<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\SendApiEmailVerificationAction;
use App\Actions\Auth\VerifyApiEmailAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class EmailVerificationController extends Controller
{
    public function send(Request $request, SendApiEmailVerificationAction $sendApiEmailVerification): JsonResponse|Response
    {
        /** @var User $user */
        $user = $request->user();

        Gate::authorize('view', $user);

        if ($user->hasVerifiedEmail()) {
            return response()->noContent();
        }

        $sendApiEmailVerification->handle($user);

        return response()->json([
            'message' => __('A verification link has been sent to your email address.'),
        ], 202);
    }

    public function verify(string $id, string $hash, VerifyApiEmailAction $verifyApiEmail): JsonResponse
    {
        $user = $verifyApiEmail->handle($id, $hash);
        $user->loadMissing(['permissions', 'roles.permissions']);

        return response()->json([
            'message' => __('Your email address has been verified.'),
            'user' => new UserResource($user),
        ]);
    }
}
