<?php

namespace App\Http\Props\AccessControl;

use App\Http\Props\PageProps;
use App\Http\Props\Pagination;
use App\Http\Props\SearchFilters;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props for `permissions/index`.
 */
#[TypeScript]
final readonly class PermissionIndexProps extends PageProps
{
    /**
     * @param  list<PermissionListItem>  $permissions
     */
    public function __construct(
        public array $permissions,
        public Pagination $pagination,
        public PermissionIndexAbilities $can,
        public SearchFilters $filters,
    ) {}
}
