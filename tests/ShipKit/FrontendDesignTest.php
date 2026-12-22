<?php

use App\Support\Architecture\ProjectLayout;
use App\Support\Architecture\ThemeContrast;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

/**
 * A scratch project with one frontend file.
 *
 * @param  array<string, string>  $exceptions
 */
function designLayout(string $path, string $source, array $exceptions = []): ProjectLayout
{
    $basePath = sys_get_temp_dir().'/shipkit-design-'.Str::uuid();
    $files = [
        $path => $source,
        'config/shipkit.php' => '<?php return '.var_export(['architecture' => ['design_token_exceptions' => $exceptions]], true).';',
    ];

    foreach ($files as $file => $contents) {
        (new Filesystem)->ensureDirectoryExists(dirname("{$basePath}/{$file}"));
        (new Filesystem)->put("{$basePath}/{$file}", $contents);
    }

    return new ProjectLayout($basePath);
}

afterEach(function () {
    foreach (glob(sys_get_temp_dir().'/shipkit-design-*', GLOB_ONLYDIR) ?: [] as $path) {
        (new Filesystem)->deleteDirectory($path);
    }
});

describe('theme contrast', function () {
    it('keeps the theme readable in light and dark', function () {
        $violations = (new ThemeContrast((string) file_get_contents(ProjectLayout::current()->path('resources/css/app.css'))))->violations();

        expect($violations)->toBeEmpty(implode(PHP_EOL, $violations));
    });

    it('fails on a colour that is hard to read in one theme', function () {
        $css = (string) file_get_contents(ProjectLayout::current()->path('resources/css/app.css'));
        $faint = preg_replace('/--muted-foreground: [^;]+;/', '--muted-foreground: #dddddd;', $css, 1);

        expect((new ThemeContrast((string) $faint))->violations())
            ->toContain('light theme: --muted-foreground on --muted has a contrast of 1.25:1, below 4.5:1; change its lightness');
    });

    it('says when it cannot read a colour', function () {
        expect((new ThemeContrast(":root {\n    --ring: tomato;\n}\n"))->violations())
            ->toContain('light theme: --ring is missing or not a solid oklch() or #rrggbb colour, so its contrast cannot be checked');
    });

    it('follows a token that names a brand colour', function (string $brand, int $violations) {
        $css = (string) file_get_contents(ProjectLayout::current()->path('resources/css/app.css'));
        $css = str_replace('@theme {', "@theme {\n    --color-brand: {$brand};", $css);
        $css = (string) preg_replace('/--primary: [^;]+;/', '--primary: var(--color-brand);', $css, 1);

        expect((new ThemeContrast($css))->violations())->toHaveCount($violations);
    })->with([
        'a readable brand' => ['#0b7a41', 0],
        'a brand too light for its text' => ['#2bd97c', 1],
    ]);
});

describe('destructive colours', function () {
    it('puts readable text on and off a destructive surface', function () {
        $violations = ProjectLayout::current()->misplacedDestructiveColours();

        expect($violations)->toBeEmpty(implode(PHP_EOL, $violations));
    });

    it('fails on a destructive colour with the wrong partner', function (string $classes) {
        $layout = designLayout('resources/js/components/ui/alert.tsx', "const x = '{$classes}';\n");

        expect($layout->misplacedDestructiveColours())->toHaveCount(1);
    })->with([
        'the on-colour with nothing behind it' => 'border text-destructive-foreground',
        'the on-colour on a tint' => 'text-destructive-foreground focus:bg-destructive/10',
        'white on the filled colour' => 'bg-destructive text-white',
    ]);

    it('passes errors on the page and text on a filled surface', function (string $classes) {
        expect(designLayout('resources/js/components/ui/alert.tsx', "const x = '{$classes}';\n")->misplacedDestructiveColours())->toBe([]);
    })->with(['text-destructive bg-destructive/5', 'bg-destructive text-destructive-foreground hover:bg-destructive/90']);
});

describe('design system classes', function () {
    it('styles the application\'s screens from the theme', function () {
        $violations = ProjectLayout::current()->designSystemViolations();

        expect($violations)->toBeEmpty(implode(PHP_EOL, $violations));
    });

    it('fails on a class that bypasses the design system', function (string $class) {
        $layout = designLayout('resources/js/pages/orders/index.tsx', "const x = (\n    <p className=\"flex {$class} p-4\" />\n);\n");

        expect($layout->designSystemViolations())->toHaveCount(1)
            ->and($layout->designSystemViolations()[0])->toStartWith('resources/js/pages/orders/index.tsx:2: ');
    })->with([
        'a named colour' => 'text-green-600',
        'a named colour in dark mode' => 'dark:bg-neutral-800',
        'a named colour with opacity' => 'border-l-indigo-500/20',
        'white' => 'bg-white',
        'a gradient stop' => 'from-violet-500',
        'a colour written in place' => 'bg-[#6366f1]',
        'gradient text' => 'bg-clip-text',
        'a transition of everything' => 'transition-all',
    ]);

    it('passes theme colours, sizes, comments, and the primitives', function (string $path, string $source) {
        expect(designLayout($path, $source)->designSystemViolations())->toBe([]);
    })->with([
        'theme colours' => ['resources/js/pages/orders/index.tsx', '<p className="text-success bg-destructive/5 border-border w-[350px] text-sm transition-colors" />'],
        'a comment' => ['resources/js/pages/orders/index.tsx', "// was text-green-600\nconst x = 1;"],
        'a primitive' => ['resources/js/components/ui/button.tsx', '<p className="text-white" />'],
    ]);

    it('skips a file recorded as a deliberate exception', function () {
        $path = 'resources/js/pages/orders/qr.tsx';

        expect(designLayout($path, '<p className="bg-white" />', [$path => 'a QR code'])->designSystemViolations())->toBe([]);
    });
});

describe('field errors', function () {
    it('ties every field\'s error to its control', function () {
        $violations = ProjectLayout::current()->unlinkedFieldViolations();

        expect($violations)->toBeEmpty(implode(PHP_EOL, $violations));
    });

    it('fails on a named control with no error tied to it', function (string $control) {
        $layout = designLayout('resources/js/pages/orders/create.tsx', "const x = (\n    {$control}\n);\n");

        expect($layout->unlinkedFieldViolations())->toHaveCount(1)
            ->and($layout->unlinkedFieldViolations()[0])->toContain('create.tsx:2:', 'wrap it in FormField');
    })->with([
        'an input' => '<Input name="email" onChange={(event) => set(event)} />',
        'a password' => '<PasswordInput id="password" name="password" />',
        'a file' => '<FileDropzone name="photo" accept="image/png" />',
        'a code' => '<InputOTP name="code"><InputOTPGroup /></InputOTP>',
    ]);

    it('passes a control FormField wires, one that names its error, and an unnamed search box', function (string $control) {
        expect(designLayout('resources/js/pages/orders/create.tsx', $control)->unlinkedFieldViolations())->toBe([]);
    })->with([
        'FormField' => '<FormField name="email" label="Email" error={errors.email}>{(control) => <Input {...control} type="email" />}</FormField>',
        'its own error' => '<Input name="email" aria-describedby="email-error" />',
        'a search box' => '<Input type="search" value={value} />',
    ]);
});
