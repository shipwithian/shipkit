<?php

namespace App\Queries\AccessControl;

use App\Concerns\SearchesText;
use App\Models\Permission;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class PermissionListQuery
{
    use SearchesText;

    /**
     * The permissions, or the ones whose name contains the search, 25 to a page.
     *
     * @return LengthAwarePaginator<int, Permission>
     */
    public function handle(?string $search = null, ?int $page = null): LengthAwarePaginator
    {
        return $this->whereContains(Permission::query(), ['name'], $search)
            ->withCount(['roles', 'users'])
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(25, page: $page)
            ->withQueryString();
    }
}
