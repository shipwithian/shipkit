<?php

use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\File;

uses(TestCase::class);

// The Browser suite opens every page in this list. Comparing it with the pages needs no browser, so
// it is checked here, where `composer ci:check` runs it.
it('lists every page, so a new page is opened in a browser too', function () {
    $pages = collect(File::allFiles(resource_path('js/pages')))
        ->map(fn (SplFileInfo $file): string => str_replace('.tsx', '', $file->getRelativePathname()))
        ->reject(fn (string $page): bool => str_contains($page, '/partials/'))
        ->sort()
        ->values()
        ->all();

    $listed = collect(browserPages())->keys()->map(fn (string $entry): string => explode(':', $entry)[0]);

    expect($listed->unique()->sort()->values()->all())->toBe($pages);
});

it('lists each page in one file only, since a later entry would silently replace an earlier one', function () {
    $entries = array_merge(...array_map(fn (string $file): array => array_keys(require $file), browserPageFiles()));

    expect(array_keys(array_filter(array_count_values($entries), fn (int $count): bool => $count > 1)))->toBeEmpty();
});
