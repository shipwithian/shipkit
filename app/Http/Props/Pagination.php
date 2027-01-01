<?php

namespace App\Http\Props;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Where a paginated page is in its list, sent next to the page's items.
 */
#[TypeScript]
final readonly class Pagination
{
    public function __construct(
        public int $current_page,
        public int $last_page,
        public int $total,
        public ?string $previous_page_url,
        public ?string $next_page_url,
    ) {}

    /**
     * Where the list is. A page past the end, which deleting the last row of the last page leaves,
     * sends the user to the page that is now last, because an empty page has no links back.
     *
     * @param  LengthAwarePaginator<array-key, mixed>  $paginator
     */
    public static function from(LengthAwarePaginator $paginator): self
    {
        if ($paginator->currentPage() > $paginator->lastPage()) {
            abort(redirect()->to($paginator->url($paginator->lastPage())));
        }

        return new self(
            current_page: $paginator->currentPage(),
            last_page: $paginator->lastPage(),
            total: $paginator->total(),
            previous_page_url: $paginator->previousPageUrl(),
            next_page_url: $paginator->nextPageUrl(),
        );
    }
}
