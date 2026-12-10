<?php

it('declares no branch alias, so the Laravel installer installs main', function () {
    $composer = json_decode((string) file_get_contents(base_path('composer.json')), true);

    expect(array_key_exists('branch-alias', $composer['extra'] ?? []))->toBeFalse('Like Laravel\'s starter kits, ShipKit installs from main. Without an alias Composer ranks the default branch as 9999999-dev, above the old tags; an alias would rank main below them and install a stale release.');
});

it('requires no ShipKit package, since a project owns all of its code', function () {
    $composer = json_decode((string) file_get_contents(base_path('composer.json')), true);
    $packages = array_keys([...$composer['require'], ...$composer['require-dev']]);

    expect(array_filter($packages, fn (string $package): bool => str_starts_with($package, 'shipwithian/')))->toBeEmpty()
        ->and($composer)->not->toHaveKey('repositories')
        ->and(is_dir(base_path('packages')))->toBeFalse();
});

it('keeps docs/branch-protection.md in created projects because .ai rules reference it', function () {
    $gitattributes = (string) file_get_contents(base_path('.gitattributes'));

    expect($gitattributes)->not->toContain('/docs/branch-protection.md export-ignore')
        ->and((string) file_get_contents(base_path('docs/branch-protection.md')))->not->toContain('repos/shipwithian/shipkit');
});
