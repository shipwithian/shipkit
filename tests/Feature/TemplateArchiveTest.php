<?php

use Symfony\Component\Process\Process;

/**
 * Tracked files that the installer archive deliberately leaves out, with the reason.
 *
 * `.gitattributes` patterns without a leading slash match in every folder, so an unanchored
 * `README.md` rule would also drop `.ai/skills/verify-app/features/README.md` from new projects.
 *
 * A project created from the archive never received these files, so only an entry whose file is
 * present can be stale.
 *
 * @var array<string, string>
 */
const ARCHIVE_EXCLUDED = [
    'README.md' => 'the template README; a new project writes its own',
    '.github/workflows/fresh-project.yml' => 'a workflow for the template itself',
    '.github/scripts/fresh-project.sh' => 'the script behind the template\'s fresh-project workflow',
    'docs/how-shipkit-was-built.md' => 'ShipKit\'s own story, not a new project\'s',
    'tests/Feature/TemplatePackageTest.php' => 'tests how the template is packaged, which a new project is not',
];

it('ships every tracked file in the installer archive except the documented few', function () {
    if (! file_exists(base_path('.git'))) {
        $this->markTestSkipped('This is not a git checkout, so there are no archive attributes to read.');
    }

    $tracked = new Process(['git', 'ls-files'], base_path());
    $tracked->mustRun();
    $files = array_values(array_filter(explode("\n", $tracked->getOutput())));

    $attributes = new Process(['git', 'check-attr', 'export-ignore', '--', ...$files], base_path());
    $attributes->mustRun();

    $ignored = [];

    foreach (explode("\n", $attributes->getOutput()) as $line) {
        if (preg_match('/^(.+): export-ignore: set$/', $line, $match)) {
            $ignored[] = $match[1];
        }
    }

    $dropped = [];

    foreach ($ignored as $path) {
        if (! array_key_exists($path, ARCHIVE_EXCLUDED)) {
            $dropped[] = "{$path} is left out of the installer archive by .gitattributes, so new projects will not receive it: anchor the pattern with a leading slash, or list the file in ARCHIVE_EXCLUDED with the reason";
        }
    }

    foreach (array_keys(ARCHIVE_EXCLUDED) as $documented) {
        if (in_array($documented, $files, true) && ! in_array($documented, $ignored, true)) {
            $dropped[] = "{$documented} is listed in ARCHIVE_EXCLUDED, but is not marked export-ignore in .gitattributes: remove the stale entry";
        }
    }

    expect($dropped)->toBeEmpty(implode(PHP_EOL, $dropped));
});
