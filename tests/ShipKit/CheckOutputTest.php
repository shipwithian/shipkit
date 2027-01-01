<?php

use App\Support\Ship\CheckOutput;
use Illuminate\Foundation\Testing\TestCase;

uses(TestCase::class);

it('keeps the failed result of a tool that is not a test runner, without its instructions', function () {
    $output = '{"tool":"pint","result":"passed"}{"tool":"phpstan","result":"failed","errors":1,"error_details":{"app/Models/Order.php":[{"line":9,"message":"No type."}]},"instructions":"Read the docs."}';

    expect(CheckOutput::failure($output, ''))
        ->toContain('app/Models/Order.php')->toContain('No type.')
        ->not->toContain('pint')
        ->not->toContain('Read the docs.');
});

it('reads the formatter, which says fail rather than failed', function () {
    expect(CheckOutput::failure("All done!\n".'{"tool":"pint","result":"fail","files":[{"path":"app/A.php"}]}', ''))
        ->toContain('app/A.php')
        ->not->toContain('All done!');
});

it('shows the step that failed when a tool prints text', function () {
    $output = "pass: All files are correctly formatted\nAll done!\n\n> types:check\n> tsc --noEmit\n\nresources/js/app.ts(1,14): error TS2322: Wrong type.\n";

    expect(CheckOutput::failure($output, 'Script npm run types:check handling the ci:check event returned with error code 2'))
        ->toBe("> tsc --noEmit\nresources/js/app.ts(1,14): error TS2322: Wrong type.");
});

it('starts at the first failed test in terminal output', function () {
    $output = "  \e[90;1m.\e[39;22m\e[31;1m⨯\e[39;22m\n  \e[41;1m FAILED \e[49;22m OrderTest > it adds up\n  Failed asserting that 1 is 2.\n  Tests: 1 failed, 9 passed\n";

    expect(CheckOutput::failure($output, ''))->toStartWith('   FAILED  OrderTest > it adds up')->toContain('1 failed, 9 passed');
});

it('counts the failed tests it leaves out', function () {
    $tests = array_fill(0, 96, ['test' => 'PagesTest', 'file' => 'PagesTest.php', 'line' => 1, 'message' => 'Broken.']);

    $failure = CheckOutput::failure((string) json_encode(['tool' => 'pest', 'result' => 'failed', 'error_details' => $tests]), '');

    expect(substr_count($failure, 'Broken.'))->toBe(10)
        ->and($failure)->toEndWith('... and 86 more failed tests.');
});
