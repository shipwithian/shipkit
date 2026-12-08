<?php

namespace App\Queries\AccessControl;

use App\Concerns\SearchesText;
use App\Models\Role;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class RoleListQuery
{
    use SearchesText;

    /**
     * The roles, or the ones whose name contains the search, 25 to a page. The page comes from the
     * request's `page` query parameter unless one is given.
     *
     * @return LengthAwarePaginator<int, Role>
     */
    public function handle(?string $search = null, ?int $page = null): LengthAwarePaginator
    {
        return $this->whereContains(Role::query(), ['name'], $search)
            ->withCount(['permissions', 'users'])
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(25, page: $page)
            ->withQueryString();
    }
}
