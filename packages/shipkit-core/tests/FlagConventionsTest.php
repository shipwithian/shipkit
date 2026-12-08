<?php

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use ShipKit\Core\Architecture\ProjectLayout;

const VALID_FLAG = <<<'PHP'
<?php

namespace App\Flags;

use Laravel\Pennant\Attributes\Name;
use ShipKit\Core\Flags\Flag;

#[Name('new-checkout')]
final class NewCheckout extends Flag {}
PHP;

const FLAG_TEST = <<<'PHP'
<?php

use App\Flags\NewCheckout;

it('shows the new checkout when the flag is on', function () {
    Feature::for($user)->activate(NewCheckout::class);
});
PHP;

/**
 * A scratch project with the given files, read through its own layout.
 *
 * @param  array<string, string>  $files
 * @return list<string>
 */
function flagViolationsOf(array $files): array
{
    $basePath = sys_get_temp_dir().'/shipkit-flags-'.Str::uuid();
    $filesystem = new Filesystem;
    $files['composer.json'] = (string) json_encode(['autoload' => ['psr-4' => ['App\\' => 'app/']]]);

    foreach ($files as $path => $contents) {
        $filesystem->ensureDirectoryExists(dirname("{$basePath}/{$path}"));
        $filesystem->put("{$basePath}/{$path}", $contents);
    }

    return (new ProjectLayout($basePath))->flagViolations();
}

afterEach(function () {
    foreach (glob(sys_get_temp_dir().'/shipkit-flags-*', GLOB_ONLYDIR) ?: [] as $path) {
        (new Filesystem)->deleteDirectory($path);
    }
});

it('accepts a flag that extends Flag and is named in a test', function () {
    expect(flagViolationsOf([
        'app/Flags/NewCheckout.php' => VALID_FLAG,
        'tests/Feature/Checkout/NewCheckoutTest.php' => FLAG_TEST,
    ]))->toBeEmpty();
});

it('accepts a project without flags', function () {
    expect(flagViolationsOf([]))->toBeEmpty();
});

it('refuses a flag that no test names', function () {
    expect(flagViolationsOf([
        'app/Flags/NewCheckout.php' => VALID_FLAG,
        'tests/Feature/Checkout/CheckoutTest.php' => "<?php\n\n// NewCheckout is mentioned only in a comment.\nit('checks out', fn () => true);\n",
    ]))->toHaveCount(1)->{0}->toContain('app/Flags/NewCheckout.php is not named in any test');
});

it('refuses a flag without a kebab-case name', function (string $name) {
    expect(flagViolationsOf([
        'app/Flags/NewCheckout.php' => str_replace("#[Name('new-checkout')]", $name, VALID_FLAG),
        'tests/Feature/Checkout/NewCheckoutTest.php' => FLAG_TEST,
    ]))->toHaveCount(1)->{0}->toContain('needs a kebab-case #[Name');
})->with([
    'no name' => [''],
    'not kebab-case' => ["#[Name('NewCheckout')]"],
]);

it('refuses a Pennant feature outside app/Flags', function () {
    expect(flagViolationsOf([
        'app/Features/NewCheckout.php' => str_replace('namespace App\Flags;', 'namespace App\Features;', VALID_FLAG),
        'tests/Feature/Checkout/NewCheckoutTest.php' => FLAG_TEST,
    ]))->toHaveCount(1)->{0}->toContain('app/Features/NewCheckout.php is a Pennant feature outside app/Flags');
});

it('requires Actions and Queries to check flags for the acting user', function (string $check, int $violations) {
    $basePath = sys_get_temp_dir().'/shipkit-flags-'.Str::uuid();
    $filesystem = new Filesystem;
    $filesystem->ensureDirectoryExists("{$basePath}/app/Actions/Checkout");
    $filesystem->put("{$basePath}/composer.json", (string) json_encode(['autoload' => ['psr-4' => ['App\\' => 'app/']]]));
    $filesystem->put("{$basePath}/app/Actions/Checkout/PlaceOrderAction.php", "<?php\n\nnamespace App\\Actions\\Checkout;\n\nclass PlaceOrderAction\n{\n    public function handle(User \$actor): bool\n    {\n        return {$check};\n    }\n}\n");

    expect((new ProjectLayout($basePath))->ambientStateViolations())->toHaveCount($violations);
})->with([
    'the default scope' => ['Feature::active(NewCheckout::class)', 1],
    'the acting user' => ['Feature::for($actor)->active(NewCheckout::class)', 0],
    'a comment that mentions the default scope and auth()' => ['/* Feature::active() and auth() read the signed-in user, so take $actor instead. */ Feature::for($actor)->active(NewCheckout::class)', 0],
]);

it('refuses a flag that does not extend Flag', function () {
    expect(flagViolationsOf([
        'app/Flags/NewCheckout.php' => str_replace(' extends Flag', '', VALID_FLAG),
        'tests/Feature/Checkout/NewCheckoutTest.php' => FLAG_TEST,
    ]))->toHaveCount(1)->{0}->toContain('must extend ShipKit\Core\Flags\Flag');
});
