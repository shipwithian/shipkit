<?php

use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Symfony\Component\Yaml\Yaml;

uses(TestCase::class);

/**
 * @return array<string, array<string, mixed>>
 */
function testsWorkflowJobs(): array
{
    return Yaml::parseFile(base_path('.github/workflows/tests.yml'))['jobs'];
}

it('deploys only the tip of the trunk', function (string $tip, string $output, string $notice) {
    $directory = storage_path('framework/testing/deploy-'.Str::uuid());
    File::ensureDirectoryExists($directory);
    File::put("{$directory}/gh", "#!/bin/sh\necho {$tip}\n");
    File::chmod("{$directory}/gh", 0755);
    File::put("{$directory}/output", '');

    try {
        $result = Process::env([
            'PATH' => "{$directory}:".getenv('PATH'),
            'GITHUB_REPOSITORY' => 'acme/cafe',
            'GITHUB_REF_NAME' => 'main',
            'GITHUB_SHA' => 'aaa111',
            'GITHUB_OUTPUT' => "{$directory}/output",
        ])->run(['bash', '-e', '-c', testsWorkflowJobs()['trunk-tip']['steps'][0]['run']]);

        expect($result->successful())->toBeTrue()
            ->and(trim(File::get("{$directory}/output")))->toBe($output)
            ->and(trim($result->output()))->toBe($notice);
    } finally {
        File::deleteDirectory($directory);
    }
})->with([
    'the tip' => ['aaa111', 'current=true', ''],
    'an older commit' => ['bbb222', '', '::notice::Not deploying aaa111: bbb222 is newer, and its own run deploys it.'],
]);

it('deploys after every check, one deploy at a time', function () {
    $deploy = testsWorkflowJobs()['deploy'];

    expect($deploy['needs'])->toBe(['ci', 'browser', 'flags-on', 'concurrency', 'trunk-tip'])
        ->and($deploy['if'])->toBe("needs.trunk-tip.outputs.current == 'true'")
        ->and($deploy['concurrency'])->toBe(['group' => 'deploy-${{ github.ref }}', 'cancel-in-progress' => false])
        ->and(Yaml::parseFile(base_path('.github/workflows/tests.yml')))->not->toHaveKey('concurrency');
});
