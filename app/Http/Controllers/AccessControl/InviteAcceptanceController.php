<?php

namespace App\Http\Controllers\AccessControl;

use App\Actions\AccessControl\AcceptInviteLinkAction;
use App\Http\Controllers\Controller;
use App\Http\Props\AccessControl\AcceptInviteProps;
use App\Http\Requests\AccessControl\AcceptInviteLinkRequest;
use App\Queries\AccessControl\ActiveInviteLinkQuery;
use App\Support\Channel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class InviteAcceptanceController extends Controller
{
    public function show(Request $request, string $token, ActiveInviteLinkQuery $activeInviteLink): Response|HttpResponse
    {
        $inviteLink = $activeInviteLink->handle($token);

        if ($inviteLink === null || $inviteLink->role === null) {
            return Inertia::render('auth/invite-unavailable')
                ->toResponse($request)
                ->setStatusCode(HttpResponse::HTTP_NOT_FOUND);
        }

        return Inertia::render('auth/accept-invite', new AcceptInviteProps(
            token: $token,
            roleName: $inviteLink->role->name,
            passwordRules: Password::defaults()->toPasswordRulesString(),
        ));
    }

    public function store(AcceptInviteLinkRequest $request, string $token, AcceptInviteLinkAction $acceptInviteLink, Channel $channel): RedirectResponse
    {
        $user = $acceptInviteLink->handle(
            token: $token,
            name: $request->string('name')->toString(),
            email: $request->string('email')->toString(),
            password: $request->string('password')->toString(),
            channel: $channel,
        );

        Auth::login($user);
        $request->session()->regenerate();

        return to_route('verification.notice');
    }
}
