<?php

namespace App\Http\Props\AccessControl;

use App\Http\Props\PageProps;
use App\Http\Props\Pagination;
use App\Http\Props\SearchFilters;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props for `roles/index`.
 */
#[TypeScript]
final readonly class RoleIndexProps extends PageProps
{
    /**
     * @param  list<RoleListItem>  $roles
     */
    public function __construct(
        public array $roles,
        public Pagination $pagination,
        public RoleIndexAbilities $can,
        public SearchFilters $filters,
    ) {}
}
