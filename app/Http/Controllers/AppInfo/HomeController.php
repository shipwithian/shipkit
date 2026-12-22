<?php

namespace App\Http\Controllers\AppInfo;

use App\Http\Controllers\Controller;
use App\Support\LinkPreview;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public landing page.
 */
class HomeController extends Controller
{
    public function __invoke(): Response
    {
        $description = config('mcp.public_description');

        return Inertia::render('welcome')->withViewData('linkPreview', new LinkPreview(
            title: config()->string('app.name'),
            url: route('home'),
            description: is_string($description) && $description !== '' ? $description : null,
        ));
    }
}
