<?php

use App\Support\Checks\ProtectedTests;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Process\FakeProcessResult;
use Illuminate\Support\Facades\Process;

uses(TestCase::class);

const CHECKS_ENFORCEMENT = <<<'MD'
| Rule | Check |
| --- | --- |
| Layers stay apart | `ArchitectureTest` |
| Invariants hold | `tests/Feature/AccessControl` |
| The doctor works | `tests/ShipKit/DoctorCommandTest.php` |
MD;

const CHECKS_FILES = [
    'tests/ShipKit/ArchitectureTest.php',
    'tests/ShipKit/DoctorCommandTest.php',
    'tests/Feature/AccessControl/RoleInvariantsTest.php',
    'tests/Feature/AccessControl/helpers.php',
    'tests/Feature/HomeTest.php',
    'app/Models/User.php',
];

const CHECKS_TEST_FILE = "<?php\n\nit('keeps layers apart', fn () => true);\n\nit('keeps models in app/Models', fn () => true);\n";

/**
 * Fake a range in which every protected test is unchanged and no commit says why. Override any call.
 *
 * @param  array<string, FakeProcessResult>  $overrides
 */
function fakeChecks(array $overrides = []): void
{
    $calls = [
        "git show 'base:.ai/rules/enforcement.md'" => Process::result(CHECKS_ENFORCEMENT),
        "git ls-tree -r --name-only 'base'" => Process::result(implode("\n", CHECKS_FILES)."\n"),
        "git log --format=%B 'base..end'" => Process::result("Add the order total\n"),
        "git diff --find-renames --name-status 'base' 'end'" => Process::result(''),
    ];

    foreach (['tests/ShipKit/ArchitectureTest.php', 'tests/ShipKit/DoctorCommandTest.php', 'tests/Feature/AccessControl/RoleInvariantsTest.php'] as $path) {
        $calls["git show 'base:{$path}'"] = Process::result(CHECKS_TEST_FILE);
        $calls["git show 'end:{$path}'"] = Process::result(CHECKS_TEST_FILE);
    }

    Process::fake([...$calls, ...$overrides]);
}

beforeEach(fn () => Process::preventStrayProcesses());

it('finds the protected tests by name, folder, and path', function () {
    expect(ProtectedTests::in(CHECKS_ENFORCEMENT, CHECKS_FILES))->toBe([
        'tests/Feature/AccessControl/RoleInvariantsTest.php',
        'tests/ShipKit/ArchitectureTest.php',
        'tests/ShipKit/DoctorCommandTest.php',
    ]);
});

it('passes a range that leaves every protected test whole', function () {
    fakeChecks();

    $this->artisan('shipkit:checks base..end')
        ->expectsOutputToContain('No protected test was weakened')
        ->assertSuccessful();

    Process::assertNotRan("git show 'end:tests/Feature/HomeTest.php'");
});

it('refuses a range that weakens a protected test', function (Closure $change, string $message) {
    fakeChecks($change());

    $this->artisan('shipkit:checks base..end')
        ->expectsOutputToContain($message)
        ->expectsOutputToContain('Weakens-check: <TestName> <reason>')
        ->assertFailed();
})->with([
    'deleting it' => [fn (): array => ["git show 'end:tests/ShipKit/ArchitectureTest.php'" => Process::result('', "fatal: path 'tests/ShipKit/ArchitectureTest.php' does not exist in 'end'", 128)], 'ArchitectureTest.php was deleted'],
    'removing a test' => [fn (): array => ["git show 'end:tests/Feature/AccessControl/RoleInvariantsTest.php'" => Process::result("<?php\n\nit('keeps layers apart', fn () => true);\n")], 'has 1 tests, down from 2'],
    'skipping a test' => [fn (): array => ["git show 'end:tests/ShipKit/DoctorCommandTest.php'" => Process::result(str_replace("fn () => true);\n\nit('keeps models", "fn () => true)->skip();\n\nit('keeps models", CHECKS_TEST_FILE))], 'gained ->skip()'],
    'commenting a test out' => [fn (): array => ["git show 'end:tests/Feature/AccessControl/RoleInvariantsTest.php'" => Process::result(str_replace("\nit('keeps models in app/Models', fn () => true);", "\n// it('keeps models in app/Models', fn () => true);", CHECKS_TEST_FILE))], 'has 1 tests, down from 2'],
    'marking a test todo' => [fn (): array => ["git show 'end:tests/ShipKit/DoctorCommandTest.php'" => Process::result(str_replace("fn () => true);\n\nit('keeps models", "fn () => true)->todo();\n\nit('keeps models", CHECKS_TEST_FILE))], 'gained ->todo()'],
    'marking a PHPUnit test incomplete' => [fn (): array => ["git show 'end:tests/ShipKit/DoctorCommandTest.php'" => Process::result(CHECKS_TEST_FILE."\n\$this->markTestIncomplete();\n")], 'gained markTestIncomplete()'],
    'running one test only' => [fn (): array => ["git show 'end:tests/ShipKit/DoctorCommandTest.php'" => Process::result(str_replace("fn () => true);\n\nit('keeps models", "fn () => true)->only();\n\nit('keeps models", CHECKS_TEST_FILE))], 'gained ->only()'],
]);

it('compares a moved protected test with its new copy', function () {
    fakeChecks([
        "git show 'end:tests/ShipKit/DoctorCommandTest.php'" => Process::result('', "fatal: path 'tests/ShipKit/DoctorCommandTest.php' does not exist in 'end'", 128),
        "git diff --find-renames --name-status 'base' 'end'" => Process::result("R097\ttests/ShipKit/DoctorCommandTest.php\ttests/Doctor/DoctorCommandTest.php\n"),
        "git show 'end:tests/Doctor/DoctorCommandTest.php'" => Process::result(CHECKS_TEST_FILE),
    ]);

    $this->artisan('shipkit:checks base..end')
        ->expectsOutputToContain('No protected test was weakened')
        ->assertSuccessful();
});

it('still refuses a moved protected test that lost tests', function () {
    fakeChecks([
        "git show 'end:tests/ShipKit/DoctorCommandTest.php'" => Process::result('', "fatal: path 'tests/ShipKit/DoctorCommandTest.php' does not exist in 'end'", 128),
        "git diff --find-renames --name-status 'base' 'end'" => Process::result("R090\ttests/ShipKit/DoctorCommandTest.php\ttests/Doctor/DoctorCommandTest.php\n"),
        "git show 'end:tests/Doctor/DoctorCommandTest.php'" => Process::result("<?php\n\nit('keeps layers apart', fn () => true);\n"),
    ]);

    $this->artisan('shipkit:checks base..end')
        ->expectsOutputToContain('has 1 tests, down from 2')
        ->assertFailed();
});

it('lets a weakening through when a commit names the test and says why', function () {
    fakeChecks([
        "git show 'end:tests/ShipKit/ArchitectureTest.php'" => Process::result('', 'fatal: does not exist', 128),
        "git log --format=%B 'base..end'" => Process::result("Split the architecture checks\n\nWeakens-check: ArchitectureTest moved into one test file per layer\n"),
    ]);

    $this->artisan('shipkit:checks base..end')
        ->expectsOutputToContain('Reason: ArchitectureTest moved into one test file per layer')
        ->assertSuccessful();
});

it('refuses a weakening that the stated reasons do not name, even beside one they do', function () {
    fakeChecks([
        "git show 'end:tests/ShipKit/ArchitectureTest.php'" => Process::result('', 'fatal: does not exist', 128),
        "git show 'end:tests/ShipKit/DoctorCommandTest.php'" => Process::result(str_replace("fn () => true);\n\nit('keeps models", "fn () => true)->skip();\n\nit('keeps models", CHECKS_TEST_FILE)),
        "git log --format=%B 'base..end'" => Process::result("Split the architecture checks\n\nWeakens-check: ArchitectureTest moved into one test file per layer\n"),
    ]);

    $this->artisan('shipkit:checks base..end')
        ->expectsOutputToContain('Reason: ArchitectureTest moved')
        ->expectsOutputToContain('DoctorCommandTest.php gained ->skip()')
        ->assertFailed();
});

it('reads ranges whose ends contain dots', function () {
    fakeChecks([
        "git show 'v7.0:.ai/rules/enforcement.md'" => Process::result('', 'fatal: does not exist', 128),
    ]);

    $this->artisan('shipkit:checks v7.0..end')
        ->expectsOutputToContain('no test is protected')
        ->assertSuccessful();
});

it('protects nothing without an enforcement file', function () {
    fakeChecks(["git show 'base:.ai/rules/enforcement.md'" => Process::result('', 'fatal: does not exist', 128)]);

    $this->artisan('shipkit:checks base..end')
        ->expectsOutputToContain('no test is protected')
        ->assertSuccessful();
});

it('refuses a range it cannot read', function (string $range) {
    $this->artisan("shipkit:checks {$range}")
        ->expectsOutputToContain('The range is <from>..<to>')
        ->assertFailed();
})->with(['one end' => ['main'], 'a symmetric range' => ['main...HEAD']]);
