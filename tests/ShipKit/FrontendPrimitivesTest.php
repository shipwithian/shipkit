<?php

use App\Support\Architecture\ProjectLayout;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

/**
 * A scratch project with the given frontend files, and the primitives it has in components/ui.
 *
 * @param  array<string, string>  $files
 * @param  list<string>  $primitives
 * @param  array<string, string>  $exceptions
 * @param  array<string, string>  $uncontained
 */
function primitivesLayout(array $files, array $primitives = ['button', 'input', 'label', 'select', 'textarea', 'table', 'dialog', 'checkbox'], array $exceptions = [], array $uncontained = []): ProjectLayout
{
    $basePath = scratchDirectory('primitives');
    $filesystem = new Filesystem;

    foreach ($primitives as $primitive) {
        $files["resources/js/components/ui/{$primitive}.tsx"] = "export function Primitive() { return <{$primitive} />; }\n";
    }

    $files['config/shipkit.php'] = '<?php return '.var_export(['architecture' => ['raw_element_exceptions' => $exceptions, 'pages_without_container' => $uncontained]], true).';';

    foreach ($files as $path => $contents) {
        $filesystem->ensureDirectoryExists(dirname("{$basePath}/{$path}"));
        $filesystem->put("{$basePath}/{$path}", $contents);
    }

    return new ProjectLayout($basePath);
}

it('builds the application\'s screens from its shadcn/ui primitives', function () {
    $violations = ProjectLayout::current()->rawElementViolations();

    expect($violations)->toBeEmpty(implode(PHP_EOL, $violations));
});

it('fails on a raw element that a primitive replaces', function (string $markup, string $element, string $primitive) {
    $layout = primitivesLayout(['resources/js/pages/orders/index.tsx' => "export default function Orders() {\n    return (\n        {$markup}\n    );\n}\n"]);

    expect($layout->rawElementViolations())->toBe(["resources/js/pages/orders/index.tsx:3: <{$element}> is hand-built; use {$primitive} from @/components/ui/".strtolower($primitive === 'Button' ? 'button' : Str::kebab($primitive))]);
})->with([
    'a button' => ['<button onClick={save}>Save</button>', 'button', 'Button'],
    'an input' => ['<input name="email" />', 'input', 'Input'],
    'a checkbox' => ['<input type="checkbox" name="agree" />', 'input', 'Checkbox'],
    'a label' => ['<label htmlFor="email">Email</label>', 'label', 'Label'],
    'a select' => ['<select name="size"></select>', 'select', 'Select'],
    'a textarea' => ['<textarea name="note" />', 'textarea', 'Textarea'],
    'a table' => ['<table className="w-full"></table>', 'table', 'Table'],
    'a dialog' => ['<dialog open>Hi</dialog>', 'dialog', 'Dialog'],
]);

it('says how to add a primitive the project does not have yet', function () {
    $layout = primitivesLayout(['resources/js/pages/orders/index.tsx' => "const t = <table />;\n"], primitives: ['button']);

    expect($layout->rawElementViolations())->toBe(['resources/js/pages/orders/index.tsx:1: <table> is hand-built; use Table from @/components/ui/table (add it with `npx shadcn@latest add table`)']);
});

it('reports a table once, not every row and cell', function () {
    $layout = primitivesLayout(['resources/js/pages/orders/partials/orders-table.tsx' => "const t = (\n<table>\n<thead><tr><th>A</th></tr></thead>\n<tbody><tr><td>1</td></tr></tbody>\n</table>\n);\n"]);

    expect($layout->rawElementViolations())->toHaveCount(1);
});

it('passes hidden form fields, the primitives themselves, and components named like elements', function () {
    $layout = primitivesLayout([
        'resources/js/pages/auth/oauth.tsx' => "const f = <form method=\"post\"><input type=\"hidden\" name=\"_token\" value={token} />\n<input\n    type=\"hidden\"\n    name=\"state\"\n/></form>;\n",
        'resources/js/pages/orders/index.tsx' => "const b = <Button><Input /><Label /><Table /><TableRow /></Button>;\nconst s: Array<input> = [];\n",
        'resources/js/components/ui/table.tsx' => "export const Table = () => <table><tr><td /></tr></table>;\n",
    ]);

    expect($layout->rawElementViolations())->toBe([]);
});

it('ignores elements in comments', function () {
    $layout = primitivesLayout(['resources/js/pages/orders/index.tsx' => "// replaced <button> with Button\n/* <table> */\nconst x = 1;\n"]);

    expect($layout->rawElementViolations())->toBe([]);
});

it('skips a file recorded as a deliberate exception', function () {
    $layout = primitivesLayout(
        ['resources/js/pages/print/receipt.tsx' => "const r = <table />;\n"],
        exceptions: ['resources/js/pages/print/receipt.tsx' => 'a printed receipt styled for paper, not the app'],
    );

    expect($layout->rawElementViolations())->toBe([]);
});

it('waits for changes before an edit or create dialog can submit', function () {
    $violations = ProjectLayout::current()->formsSubmittingWithoutChanges();

    expect($violations)->toBeEmpty(implode(PHP_EOL, $violations));
});

it('fails on an edit or create dialog whose form never checks for changes', function (string $path, string $form) {
    $layout = primitivesLayout([$path => $form]);

    expect($layout->formsSubmittingWithoutChanges())->toBe(["{$path}: its save button can submit an unchanged form; disable it with `processing || !isDirty` (or `form.isDirty` with useForm)"]);
})->with([
    'a Form component' => ['resources/js/pages/menu/partials/edit-item-dialog.tsx', "<Form>{({ processing }) => <Button disabled={processing}>Save</Button>}</Form>\n"],
    'useForm' => ['resources/js/pages/menu/partials/create-item-dialog.tsx', "const form = useForm({ name: '' });\n<Button disabled={form.processing}>Create</Button>\n"],
]);

it('passes a dialog that waits for changes, and leaves delete dialogs and other files alone', function () {
    $layout = primitivesLayout([
        'resources/js/pages/menu/partials/edit-item-dialog.tsx' => "<Form>{({ processing, isDirty }) => <Button disabled={processing || !isDirty}>Save</Button>}</Form>\n",
        'resources/js/pages/menu/partials/create-item-dialog.tsx' => "const form = useForm({});\n<Button disabled={form.processing || !form.isDirty}>Create</Button>\n",
        'resources/js/pages/menu/partials/delete-item-dialog.tsx' => "<Form>{({ processing }) => <Button disabled={processing}>Delete</Button>}</Form>\n",
        'resources/js/pages/menu/partials/edit-item-preview.tsx' => "export const Preview = () => <p>Not a form</p>;\n",
    ]);

    expect($layout->formsSubmittingWithoutChanges())->toBe([]);
});

describe('file inputs', function () {
    it('takes files through the drop zone', function () {
        $violations = ProjectLayout::current()->bareFileInputViolations();

        expect($violations)->toBeEmpty(implode(PHP_EOL, $violations));
    });

    it('fails on a bare file input', function (string $input) {
        $layout = primitivesLayout(['resources/js/pages/orders/create.tsx' => "const x = (\n    {$input}\n);\n"]);

        expect($layout->bareFileInputViolations())->toBe(['resources/js/pages/orders/create.tsx:2: a bare file input; use FileDropzone from @/components/file-dropzone']);
    })->with([
        'alone' => '<Input type="file" name="photo" />',
        'inside FormField, with a handler' => '<Input {...control} onChange={(event) => set(event)} type="file" />',
        'as an expression' => "<Input type={'file'} />",
    ]);

    it('passes the drop zone, other inputs, and the component itself', function () {
        $layout = primitivesLayout([
            'resources/js/pages/orders/create.tsx' => "<><Input type=\"text\" /><FileDropzone {...control} /></>;\n",
            'resources/js/components/file-dropzone.tsx' => "<Input type=\"file\" />;\n",
        ]);

        expect($layout->bareFileInputViolations())->toBe([]);
    });
});

describe('unsaved changes', function () {
    it('asks before a form\'s changes are lost', function () {
        $violations = ProjectLayout::current()->formsLosingUnsavedChanges();

        expect($violations)->toBeEmpty(implode(PHP_EOL, $violations));
    });

    it('fails on a form that lets its changes go', function (string $form, string $lost) {
        $layout = primitivesLayout(['resources/js/pages/menu/partials/edit-item-dialog.tsx' => $form]);

        expect($layout->formsLosingUnsavedChanges())->toHaveCount(1)
            ->and($layout->formsLosingUnsavedChanges()[0])->toStartWith("resources/js/pages/menu/partials/edit-item-dialog.tsx: {$lost}");
    })->with([
        'leaving the page' => ['<Form>{({ isDirty }) => <Button disabled={!isDirty} />}</Form>', 'leaving'],
        'closing the dialog' => ['<Dialog onOpenChange={setOpen}><Form>{({ isDirty }) => <UnsavedChanges when={isDirty} />}</Form></Dialog>', 'closing the dialog'],
    ]);

    it('passes a guarded page, a guarded dialog, and a form with nothing to save', function () {
        $layout = primitivesLayout([
            'resources/js/pages/menu/edit.tsx' => '<Form>{({ isDirty }) => <UnsavedChanges when={isDirty} />}</Form>',
            'resources/js/pages/menu/partials/edit-item-dialog.tsx' => 'const unsaved = useUnsavedChanges(setOpen); <Dialog><Form>{({ isDirty }) => <UnsavedChanges when={isDirty} onChange={unsaved.track} />}</Form></Dialog>',
            'resources/js/pages/menu/create.tsx' => '<Form>{({ isDirty }) => <FormDraft name="new-item" when={isDirty} />}</Form>',
            'resources/js/pages/menu/partials/delete-item-dialog.tsx' => '<Dialog><Form>{({ processing }) => <Button disabled={processing} />}</Form></Dialog>',
        ]);

        expect($layout->formsLosingUnsavedChanges())->toBe([]);
    });
});

describe('page containers', function () {
    $app = <<<'TSX'
    void createInertiaApp({
        layout: (name) => {
            switch (true) {
                case name === 'welcome' || name.startsWith('errors/'):
                    return null;
                case ['settings/', 'users/'].some((prefix) =>
                    name.startsWith(prefix),
                ):
                    return [AppLayout, SettingsLayout];
                default:
                    return AppLayout;
            }
        },
    });
    TSX;

    it('wraps every app page in a page container', function () {
        $violations = ProjectLayout::current()->pagesWithoutContainer();

        expect($violations)->toBeEmpty(implode(PHP_EOL, $violations));
    });

    it('fails on an app page whose content would touch the screen edges', function (string $page) use ($app) {
        $layout = primitivesLayout(['resources/js/app.tsx' => $app, 'resources/js/pages/orders/index.tsx' => $page]);

        expect($layout->pagesWithoutContainer())->toBe(['resources/js/pages/orders/index.tsx: its content runs flush against the sidebar and screen edge; wrap it in <PageContainer> from @/components/page-container']);
    })->with([
        'a bare element' => "export default function Orders() { return <div>Orders</div>; }\n",
        'an unused import' => "import { PageContainer } from '@/components/page-container';\nconst x = <div />;\n",
        'a comment' => "// <PageContainer>\nconst x = <div />;\n",
    ]);

    it('passes contained pages, partials, pages laid out elsewhere, and recorded exceptions', function () use ($app) {
        $bare = "const x = <div />;\n";
        $layout = primitivesLayout([
            'resources/js/app.tsx' => $app,
            'resources/js/pages/orders/index.tsx' => "const x = (\n    <PageContainer className=\"gap-4\">Orders</PageContainer>\n);\n",
            'resources/js/pages/orders/partials/orders-table.tsx' => $bare,
            'resources/js/pages/welcome.tsx' => $bare,
            'resources/js/pages/errors/show.tsx' => $bare,
            'resources/js/pages/settings/profile.tsx' => $bare,
            'resources/js/pages/users/index.tsx' => $bare,
            'resources/js/pages/map/index.tsx' => $bare,
        ], uncontained: ['resources/js/pages/map/index.tsx' => 'a map fills the screen']);

        expect($layout->pagesWithoutContainer())->toBe([]);
    });

    it('fails when it cannot read which pages have their own layout', function () {
        $layout = primitivesLayout([
            'resources/js/app.tsx' => 'void createInertiaApp({ layout: layoutFor });',
            'resources/js/pages/orders/index.tsx' => "const x = <PageContainer />;\n",
        ]);

        expect($layout->pagesWithoutContainer())->toHaveCount(1)
            ->and($layout->pagesWithoutContainer()[0])->toStartWith('resources/js/app.tsx: no page could be checked');
    });
});
