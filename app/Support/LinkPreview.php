<?php

namespace App\Support;

/**
 * What a chat app or social network shows when someone shares a page's link. `app.blade.php` writes
 * it into the page's head on the server, because those apps read the page without running its
 * scripts. Anyone the link is sent to sees it, so give one only to a page anyone may open.
 */
final readonly class LinkPreview
{
    /**
     * @param  string  $url  the page's own absolute address, without filters or tracking
     * @param  ?string  $image  an absolute address, about 1200 by 630 pixels; not SVG, which most apps skip
     */
    public function __construct(
        public string $title,
        public string $url,
        public ?string $description = null,
        public ?string $image = null,
    ) {}
}
