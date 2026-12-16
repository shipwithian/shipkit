<?php

namespace App\Http\Controllers\AccessControl;

use App\Actions\AccessControl\CreatePermissionAction;
use App\Actions\AccessControl\DeletePermissionAction;
use App\Actions\AccessControl\UpdatePermissionAction;
use App\Http\Controllers\Controller;
use App\Http\Props\AccessControl\PermissionAbilities;
use App\Http\Props\AccessControl\PermissionIndexAbilities;
use App\Http\Props\AccessControl\PermissionIndexProps;
use App\Http\Props\AccessControl\PermissionListItem;
use App\Http\Props\Pagination;
use App\Http\Props\SearchFilters;
use App\Http\Requests\AccessControl\ListRequest;
use App\Http\Requests\AccessControl\StorePermissionRequest;
use App\Http\Requests\AccessControl\UpdatePermissionRequest;
use App\Models\Permission;
use App\Queries\AccessControl\PermissionListQuery;
use App\Support\Channel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PermissionController extends Controller
{
    public function index(ListRequest $request, PermissionListQuery $permissionList): Response
    {
        Gate::authorize('viewAny', Permission::class);

        $permissions = $permissionList->handle($request->search());

        return Inertia::render('permissions/index', new PermissionIndexProps(
            permissions: array_values(array_map(
                fn (Permission $permission): PermissionListItem => PermissionListItem::from($permission, new PermissionAbilities(
                    update: Gate::allows('update', $permission),
                    delete: Gate::allows('delete', $permission),
                )),
                $permissions->items(),
            )),
            pagination: Pagination::from($permissions),
            filters: new SearchFilters(search: $request->search()),
            can: new PermissionIndexAbilities(create: Gate::allows('create', Permission::class)),
        ));
    }

    public function store(
        StorePermissionRequest $request,
        CreatePermissionAction $createPermission,
        Channel $channel,
    ): RedirectResponse {
        Gate::authorize('create', Permission::class);

        $createPermission->handle($request->string('name')->toString(), $channel);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Permission created.')]);

        return to_route('permissions.index');
    }

    public function update(
        UpdatePermissionRequest $request,
        Permission $permission,
        UpdatePermissionAction $updatePermission,
        Channel $channel,
    ): RedirectResponse {
        Gate::authorize('update', $permission);

        $updatePermission->handle($permission, $request->string('name')->toString(), $channel);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Permission updated.')]);

        return to_route('permissions.index');
    }

    public function destroy(
        Permission $permission,
        DeletePermissionAction $deletePermission,
        Channel $channel,
    ): RedirectResponse {
        Gate::authorize('delete', $permission);

        $deletePermission->handle($permission, $channel);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Permission deleted.')]);

        return to_route('permissions.index');
    }
}
