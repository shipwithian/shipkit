<?php

namespace App\Http\Controllers\AccessControl;

use App\Actions\AccessControl\CreateInviteLinkAction;
use App\Actions\AccessControl\RevokeInviteLinkAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\AccessControl\StoreInviteLinkRequest;
use App\Models\InviteLink;
use App\Models\User;
use App\Support\Channel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class InviteLinkController extends Controller
{
    public function store(StoreInviteLinkRequest $request, CreateInviteLinkAction $createInviteLink, Channel $channel): RedirectResponse
    {
        Gate::authorize('create', InviteLink::class);

        /** @var User $actor */
        $actor = $request->user();
        $expiresInDays = $request->validated('expires_in_days');
        $maxUses = $request->validated('max_uses');

        $createInviteLink->handle(
            actor: $actor,
            roleId: $request->string('role')->toString(),
            channel: $channel,
            label: $request->validated('label'),
            expiresAt: is_numeric($expiresInDays) ? now()->addDays((int) $expiresInDays) : null,
            maxUses: is_numeric($maxUses) ? (int) $maxUses : null,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invite link created.')]);

        return to_route('users.index');
    }

    public function destroy(Request $request, InviteLink $inviteLink, RevokeInviteLinkAction $revokeInviteLink, Channel $channel): RedirectResponse
    {
        Gate::authorize('delete', $inviteLink);

        /** @var User $actor */
        $actor = $request->user();
        $revokeInviteLink->handle($actor, $inviteLink, $channel);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invite link revoked.')]);

        return back();
    }
}
