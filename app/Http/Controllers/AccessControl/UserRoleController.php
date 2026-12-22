<?php

namespace App\Http\Controllers\AccessControl;

use App\Actions\AccessControl\SyncUserRolesAction;
use App\Http\Controllers\Controller;
use App\Http\Props\AccessControl\AssignableRole;
use App\Http\Props\AccessControl\InviteLinkAbilities;
use App\Http\Props\AccessControl\InviteLinkListItem;
use App\Http\Props\AccessControl\UserIndexAbilities;
use App\Http\Props\AccessControl\UserListFilters;
use App\Http\Props\AccessControl\UserRoleIndexProps;
use App\Http\Props\AccessControl\UserRoleListItem;
use App\Http\Props\Pagination;
use App\Http\Requests\AccessControl\UpdateUserRolesRequest;
use App\Http\Requests\AccessControl\UserListRequest;
use App\Models\InviteLink;
use App\Models\Role;
use App\Models\User;
use App\Queries\AccessControl\AssignableRoleListQuery;
use App\Queries\AccessControl\InviteLinkListQuery;
use App\Queries\AccessControl\UserRoleListQuery;
use App\Support\Channel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class UserRoleController extends Controller
{
    public function index(
        UserListRequest $request,
        UserRoleListQuery $userRoleList,
        AssignableRoleListQuery $assignableRoleList,
        InviteLinkListQuery $inviteLinkList,
    ): Response {
        Gate::authorize('viewAny', User::class);

        $canViewInvites = Gate::allows('viewAny', InviteLink::class);
        $users = $userRoleList->handle($request->search(), $request->roleId());

        return Inertia::render('users/index', new UserRoleIndexProps(
            users: array_values(array_map(UserRoleListItem::from(...), $users->items())),
            pagination: Pagination::from($users),
            roles: array_values(array_map(AssignableRole::from(...), $assignableRoleList->handle()->all())),
            filters: new UserListFilters(search: $request->search(), role: $request->roleId()),
            inviteLinks: $canViewInvites
                ? array_values(array_map(fn (InviteLink $inviteLink): InviteLinkListItem => InviteLinkListItem::from($inviteLink, new InviteLinkAbilities(
                    viewUrl: Gate::allows('viewUrl', $inviteLink),
                    revoke: Gate::allows('delete', $inviteLink),
                )), $inviteLinkList->handle()->all()))
                : [],
            can: new UserIndexAbilities(
                create: Gate::allows('create', User::class),
                assignRoles: Gate::allows('assignToUsers', Role::class),
                viewInvites: $canViewInvites,
                createInvites: Gate::allows('create', InviteLink::class),
            ),
        ));
    }

    public function update(
        UpdateUserRolesRequest $request,
        User $user,
        SyncUserRolesAction $syncUserRoles,
        Channel $channel,
    ): RedirectResponse {
        Gate::authorize('assignToUsers', Role::class);

        /** @var array<int, string> $roleIds */
        $roleIds = $request->validated('roles');
        /** @var User $actor */
        $actor = $request->user();
        $syncUserRoles->handle($actor, $user, $roleIds, $channel);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('User roles updated.')]);

        return back();
    }
}
