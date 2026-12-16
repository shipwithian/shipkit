<?php

namespace App\Http\Controllers\AccessControl;

use App\Actions\AccessControl\CreateRoleAction;
use App\Actions\AccessControl\DeleteRoleAction;
use App\Actions\AccessControl\UpdateRoleAction;
use App\Http\Controllers\Controller;
use App\Http\Props\AccessControl\RoleAbilities;
use App\Http\Props\AccessControl\RoleIndexAbilities;
use App\Http\Props\AccessControl\RoleIndexProps;
use App\Http\Props\AccessControl\RoleListItem;
use App\Http\Props\Pagination;
use App\Http\Props\SearchFilters;
use App\Http\Requests\AccessControl\ListRequest;
use App\Http\Requests\AccessControl\StoreRoleRequest;
use App\Http\Requests\AccessControl\UpdateRoleRequest;
use App\Models\Role;
use App\Queries\AccessControl\RoleListQuery;
use App\Support\Channel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    public function index(ListRequest $request, RoleListQuery $roleList): Response
    {
        Gate::authorize('viewAny', Role::class);

        $roles = $roleList->handle($request->search());

        return Inertia::render('roles/index', new RoleIndexProps(
            roles: array_values(array_map(
                fn (Role $role): RoleListItem => RoleListItem::from($role, new RoleAbilities(
                    update: Gate::allows('update', $role),
                    delete: Gate::allows('delete', $role),
                    assignPermissions: Gate::allows('assignPermissions', $role),
                )),
                $roles->items(),
            )),
            pagination: Pagination::from($roles),
            filters: new SearchFilters(search: $request->search()),
            can: new RoleIndexAbilities(create: Gate::allows('create', Role::class)),
        ));
    }

    public function store(StoreRoleRequest $request, CreateRoleAction $createRole, Channel $channel): RedirectResponse
    {
        Gate::authorize('create', Role::class);

        $createRole->handle($request->string('name')->toString(), $channel);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Role created.')]);

        return to_route('roles.index');
    }

    public function update(
        UpdateRoleRequest $request,
        Role $role,
        UpdateRoleAction $updateRole,
        Channel $channel,
    ): RedirectResponse {
        Gate::authorize('update', $role);

        $updateRole->handle($role, $request->string('name')->toString(), $channel);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Role updated.')]);

        return to_route('roles.index');
    }

    public function destroy(Role $role, DeleteRoleAction $deleteRole, Channel $channel): RedirectResponse
    {
        Gate::authorize('delete', $role);

        $deleteRole->handle($role, $channel);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Role deleted.')]);

        return to_route('roles.index');
    }
}
