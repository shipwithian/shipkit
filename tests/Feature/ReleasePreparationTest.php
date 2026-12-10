<?php

it('ranks main below every release, so the Laravel installer installs a release', function () {
    $composer = json_decode((string) file_get_contents(base_path('composer.json')), true);

    expect($composer['extra']['branch-alias']['dev-main'] ?? null)->toBe('0.x-dev', 'The Laravel installer runs create-project with --stability=dev and no version, so without this alias Composer ranks main, which may hold unreleased work, above every tested release.');
});

it('requires no ShipKit package, since a project owns all of its code', function () {
    $composer = json_decode((string) file_get_contents(base_path('composer.json')), true);
    $packages = array_keys([...$composer['require'], ...$composer['require-dev']]);

    expect(array_filter($packages, fn (string $package): bool => str_starts_with($package, 'shipwithian/')))->toBeEmpty()
        ->and($composer)->not->toHaveKey('repositories')
        ->and(is_dir(base_path('packages')))->toBeFalse();
});
