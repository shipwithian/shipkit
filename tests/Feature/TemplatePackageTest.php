<?php

use Illuminate\Support\Facades\File;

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

it('declares no named class in a test file, since the Laravel installer would flatten it', function () {
    $declaring = [];

    foreach (File::allFiles(base_path('tests')) as $file) {
        if (! str_ends_with($file->getFilename(), 'Test.php')) {
            continue;
        }

        $tokens = array_values(array_filter(
            PhpToken::tokenize($file->getContents()),
            fn (PhpToken $token): bool => ! $token->isIgnorable(),
        ));

        foreach ($tokens as $index => $token) {
            $next = $tokens[$index + 1] ?? null;

            if ($token->is(T_CLASS) && $next?->is(T_STRING)) {
                $declaring[] = "{$file->getRelativePathname()} declares {$next->text}";
            }
        }
    }

    expect($declaring)->toBeEmpty('`laravel new --pest` runs `pest --drift`, which turns a class declared in a *Test.php file into loose functions and breaks the new project\'s suite. Move these to a Fixtures folder:'.PHP_EOL.implode(PHP_EOL, $declaring));
});

it('leaves the files Boost rewrites during installation out of the format check', function (string $file) {
    expect((string) file_get_contents(base_path('vite.config.ts')))->toContain("'{$file}'");
})->with(['.mcp.json', 'boost.json', 'AGENTS.md', 'CLAUDE.md']);
