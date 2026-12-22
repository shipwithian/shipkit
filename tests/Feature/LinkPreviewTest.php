<?php

use App\Models\InviteLink;
use App\Models\User;
use App\Support\LinkPreview;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/**
 * The preview tags in a page's HTML, which is all that apps showing a shared link read.
 *
 * @return array<string, string>
 */
function previewTags(string $html): array
{
    preg_match_all('/<meta (?:property|name)="((?:og|twitter):[^"]+)" content="([^"]*)">/', $html, $tags);

    return array_combine($tags[1], array_map(htmlspecialchars_decode(...), $tags[2]));
}

it('describes the landing page with the app\'s name and public description', function () {
    config(['app.name' => 'Satin Cafe', 'mcp.public_description' => 'A cafe in Manila. Order ahead for pickup.']);

    $html = $this->get(route('home'))->assertOk()->getContent();

    expect(previewTags($html))->toBe([
        'og:type' => 'website',
        'og:site_name' => 'Satin Cafe',
        'og:title' => 'Satin Cafe',
        'og:url' => route('home'),
        'og:description' => 'A cafe in Manila. Order ahead for pickup.',
        'twitter:card' => 'summary',
    ]);
});

it('leaves the description out while the app has none', function (?string $description) {
    config(['mcp.public_description' => $description]);

    $html = $this->get(route('home'))->assertOk()->getContent();

    expect(previewTags($html))->toHaveKey('og:title')->not->toHaveKey('og:description');
})->with(['unset' => [null], 'empty' => ['']]);

it('shows a large picture when the page has one, and escapes what people wrote', function () {
    Route::get('/preview-test', fn () => Inertia::render('welcome')->withViewData('linkPreview', new LinkPreview(
        title: 'Tea & "cake"',
        url: 'https://example.com/tea',
        description: '<script>alert(1)</script>',
        image: 'https://example.com/tea.jpg',
    )))->middleware('web');

    $html = $this->get('/preview-test')->assertOk()->assertDontSee('<script>alert(1)</script>', false)->getContent();

    expect(previewTags($html))->toMatchArray([
        'og:title' => 'Tea & "cake"',
        'og:description' => '<script>alert(1)</script>',
        'og:image' => 'https://example.com/tea.jpg',
        'twitter:card' => 'summary_large_image',
    ]);
});

it('adds no preview to a page that does not ask for one', function (Closure $url) {
    expect(previewTags($this->get($url())->assertOk()->getContent()))->toBe([]);
})->with([
    'an invite' => [fn (): string => route('invites.show', InviteLink::factory()->create()->token)],
    'a signed-in page' => [function (): string {
        test()->actingAs(User::factory()->create());

        return route('dashboard');
    }],
]);
