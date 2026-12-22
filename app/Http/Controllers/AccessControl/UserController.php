<?php

namespace App\Http\Controllers\AccessControl;

use App\Actions\AccessControl\AddMemberAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\AccessControl\StoreUserRequest;
use App\Models\User;
use App\Support\Channel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class UserController extends Controller
{
    public function store(StoreUserRequest $request, AddMemberAction $addMember, Channel $channel): RedirectResponse
    {
        Gate::authorize('create', User::class);

        /** @var User $actor */
        $actor = $request->user();
        $addMember->handle(
            $actor,
            $request->string('name')->toString(),
            $request->string('email')->toString(),
            $request->string('role')->toString(),
            $channel,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Member added. We emailed them a link to set their password.')]);

        return to_route('users.index');
    }
}
