<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ReadsStringOptions;
use App\Support\Scaffold\ResourceField;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Most features start as a list people add to, edit, and delete from. This writes that whole slice,
 * from the table to the page, the AI-client tools, and their tests, so the work left is what makes
 * the feature different: its rules, its wording, and who may do what.
 */
#[Signature('make:feature-resource
    {feature : The feature in StudlyCase, such as Suppliers; created when it does not exist}
    {model : The record in the singular, such as Supplier}
    {fields* : Each field as name:type, or name:type:optional when it may stay empty, such as name:string phone:string:optional}')]
#[Description('Write a working, tested list feature: table, model, policy, Actions, Queries, page, and MCP tools')]
class MakeFeatureResourceCommand extends Command
{
    use ReadsStringOptions;

    /** How many fields beside the first get a column, which is what fits a desktop with long values. */
    private const int COLUMNS = 3;

    public function handle(Filesystem $files): int
    {
        $feature = $this->stringOption('feature') ?? '';
        $model = $this->stringOption('model') ?? '';

        foreach (['feature' => $feature, 'model' => $model] as $label => $name) {
            if (! preg_match('/^[A-Z][A-Za-z0-9]*$/', $name) || $name !== Str::studly($name)) {
                $this->components->error("The {$label} is in StudlyCase, such as Suppliers or Supplier; got \"{$name}\".");

                return self::FAILURE;
            }
        }

        if (Str::plural($model) === $model) {
            $this->components->error("Name the record in the singular, and one whose plural differs; got \"{$model}\".");

            return self::FAILURE;
        }

        try {
            $fields = array_values(array_map(ResourceField::parse(...), (array) $this->argument('fields')));
        } catch (InvalidArgumentException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($fields === [] || $fields[0]->type !== 'string' || $fields[0]->optional) {
            $this->components->error('The first field names the record in its list and its dialogs, so it is a required string, such as name:string.');

            return self::FAILURE;
        }

        if (count(array_unique(array_column($fields, 'name'))) !== count($fields)) {
            $this->components->error('Two fields have the same name.');

            return self::FAILURE;
        }

        $targets = $this->targets($feature, $model);
        $taken = [
            ...array_filter(array_keys($targets), fn (string $path): bool => $files->exists(base_path($path))),
            ...$files->glob(base_path('database/migrations/*_create_'.Str::snake(Str::plural($model)).'_table.php')),
            ...array_filter(['app/Enums/'.Str::singular($feature).'Permission.php'], fn (string $path): bool => $files->exists(base_path($path))),
        ];

        if ($taken !== []) {
            $this->components->error("This writes a feature's first list, and some of it exists already: ".implode(', ', $taken).'. Copy the shape of the files it has instead.');

            return self::FAILURE;
        }

        $slug = Str::kebab($feature);

        if (! $files->exists(base_path(".ai/rules/features/{$slug}.md")) && $this->call('make:feature', ['name' => $feature, '--model' => $model]) !== self::SUCCESS) {
            return self::FAILURE;
        }

        $permission = 'manage '.Str::lower(Str::headline(Str::plural($model))).' resource';

        if ($this->call('make:feature-permissions', ['feature' => $feature, 'names' => [$permission]]) !== self::SUCCESS) {
            return self::FAILURE;
        }

        $replacements = $this->replacements($feature, $model, $permission, $fields);

        foreach ($targets as $path => $stub) {
            $files->ensureDirectoryExists(dirname(base_path($path)));
            $files->put(base_path($path), strtr($files->get(__DIR__."/../../../stubs/feature-resource/{$stub}.stub"), $replacements));
            $files->delete(dirname(base_path($path)).'/.gitkeep');
        }

        $this->addRoutes($files, $slug, $feature, $model);
        $this->describe($files, $slug, $replacements);

        $this->components->info("Wrote the {$feature} list: ".count($targets).' files, from its table to its page, tools, and tests.');
        $this->components->bulletList([
            'Finish it with `composer types:generate && composer fix`, which also puts every file in the house style. It then passes every check.',
            "Now make it yours: the vocabulary and invariants in .ai/rules/features/{$slug}.md, who may see and do what in the policy, the page's wording, the icon in resources/js/navigation/{$slug}.ts, and each column's width.",
            'Anyone with the permission "'.$permission.'" may see and change everything; the super admin has it once seeded.',
            'Deleting is permanent. When people would rather archive, replace it, page and tool alike.',
            'Add its journey to .ai/skills/verify-app/features/.',
        ]);

        return self::SUCCESS;
    }

    /**
     * @return array<string, string> each file and the stub it comes from
     */
    private function targets(string $feature, string $model): array
    {
        $models = Str::plural($model);
        $kebab = Str::kebab($model);
        $slug = Str::kebab($models);
        $pages = "resources/js/pages/{$slug}";

        return [
            'database/migrations/'.now()->subSecond()->format('Y_m_d_His').'_create_'.Str::snake($models).'_table.php' => 'migration',
            "database/factories/{$model}Factory.php" => 'factory',
            "app/Models/{$model}.php" => 'model',
            "app/Policies/{$model}Policy.php" => 'policy',
            "app/Concerns/{$model}ValidationRules.php" => 'rules',
            "app/Actions/{$feature}/Create{$model}Action.php" => 'create-action',
            "app/Actions/{$feature}/Update{$model}Action.php" => 'update-action',
            "app/Actions/{$feature}/Delete{$model}Action.php" => 'delete-action',
            "app/Queries/{$feature}/{$model}FindQuery.php" => 'find-query',
            "app/Queries/{$feature}/{$model}ListQuery.php" => 'list-query',
            "app/Http/Requests/{$feature}/Save{$model}Request.php" => 'request',
            "app/Http/Props/{$feature}/{$model}Abilities.php" => 'abilities',
            "app/Http/Props/{$feature}/{$model}IndexAbilities.php" => 'index-abilities',
            "app/Http/Props/{$feature}/{$model}IndexProps.php" => 'index-props',
            "app/Http/Props/{$feature}/{$model}ListItem.php" => 'list-item',
            "app/Http/Controllers/{$feature}/{$model}Controller.php" => 'controller',
            "app/Mcp/Concerns/Presents{$models}.php" => 'presents',
            "app/Mcp/Tools/{$feature}/List{$models}Tool.php" => 'list-tool',
            "app/Mcp/Tools/{$feature}/Create{$model}Tool.php" => 'create-tool',
            "app/Mcp/Tools/{$feature}/Update{$model}Tool.php" => 'update-tool',
            "app/Mcp/Tools/{$feature}/Delete{$model}Tool.php" => 'delete-tool',
            'resources/js/navigation/'.Str::kebab($feature).'.ts' => 'nav',
            "{$pages}/index.tsx" => 'page',
            "{$pages}/partials/{$slug}-table.tsx" => 'table',
            "{$pages}/partials/{$kebab}-form.tsx" => 'form',
            "{$pages}/partials/create-{$kebab}-dialog.tsx" => 'create-dialog',
            "{$pages}/partials/edit-{$kebab}-dialog.tsx" => 'edit-dialog',
            "{$pages}/partials/delete-{$kebab}-dialog.tsx" => 'delete-dialog',
            'tests/Browser/pages/'.Str::kebab($feature).'.php' => 'browser-pages',
            "tests/Feature/{$feature}/{$model}ManagementTest.php" => 'management-test',
            "tests/Feature/{$feature}/{$model}ToolsTest.php" => 'tools-test',
        ];
    }

    /**
     * @param  non-empty-list<ResourceField>  $fields
     * @return array<string, string>
     */
    private function replacements(string $feature, string $model, string $permission, array $fields): array
    {
        $models = Str::plural($model);
        $words = Str::lower(Str::headline($model));
        $wordsPlural = Str::lower(Str::headline($models));
        $record = Str::camel($model);
        $lines = fn (callable $line): string => implode("\n", array_map($line, $fields, array_keys($fields)));
        $list = fn (callable $item): string => implode(', ', array_map($item, $fields, array_keys($fields)));
        $quote = fn (ResourceField $field): string => "'{$field->name}'";
        $searchable = array_values(array_filter($fields, fn (ResourceField $field): bool => $field->isText()));
        $columns = array_slice(array_values(array_filter(array_slice($fields, 1), fn (ResourceField $field): bool => $field->type !== 'text')), 0, self::COLUMNS);
        $dates = array_filter($fields, fn (ResourceField $field): bool => $field->type === 'date');
        $casts = implode("\n", array_map(fn (ResourceField $field): string => "            '{$field->name}' => 'date',", $dates));

        return [
            '{{ Feature }}' => $feature,
            '{{ Model }}' => $model,
            '{{ Models }}' => $models,
            '{{ var }}' => $record,
            '{{ vars }}' => Str::camel($models),
            '{{ snake }}' => Str::snake($model),
            '{{ snakes }}' => Str::snake($models),
            '{{ table }}' => Str::snake($models),
            '{{ kebab }}' => Str::kebab($model),
            '{{ slug }}' => Str::kebab($models),
            '{{ words }}' => $words,
            '{{ a words }}' => (preg_match('/^[aeiou]/', $words) === 1 ? 'an ' : 'a ').$words,
            '{{ Words }}' => Str::ucfirst($words),
            '{{ wordsPlural }}' => $wordsPlural,
            '{{ Title }}' => Str::ucfirst($wordsPlural),
            '{{ Enum }}' => Str::singular($feature).'Permission',
            '{{ Case }}' => Str::studly($permission),
            '{{ title }}' => $fields[0]->name,
            '{{ titleLabelLower }}' => Str::lower($fields[0]->label()),
            '{{ columns }}' => $lines(fn (ResourceField $field): string => $field->column()),
            '{{ properties }}' => $lines(fn (ResourceField $field): string => $field->property()),
            '{{ names }}' => $list($quote),
            '{{ required }}' => implode(', ', array_map($quote, array_filter($fields, fn (ResourceField $field): bool => ! $field->optional))),
            '{{ casts }}' => $casts === '' ? '' : "\n    /**\n     * @return array<string, string>\n     */\n    protected function casts(): array\n    {\n        return [\n{$casts}\n        ];\n    }\n",
            '{{ fakes }}' => $lines(fn (ResourceField $field): string => $field->fake()),
            '{{ rules }}' => $lines(fn (ResourceField $field): string => $field->rules()),
            '{{ parameters }}' => $list(fn (ResourceField $field): string => "{$field->phpType()} {$field->variable()}"),
            '{{ attributes }}' => $list(fn (ResourceField $field): string => "'{$field->name}' => {$field->variable()}"),
            '{{ shape }}' => 'array{'.$list(fn (ResourceField $field): string => $field->inputShape()).'}',
            '{{ outputShape }}' => 'array{id: string, '.$list(fn (ResourceField $field): string => $field->outputShape()).'}',
            '{{ validatedArguments }}' => $list(fn (ResourceField $field): string => $field->validatedArgument()),
            '{{ searchable }}' => implode(', ', array_map($quote, $searchable)),
            '{{ searchLabels }}' => implode(' or ', array_map(fn (ResourceField $field): string => Str::lower($field->label()), $searchable)),
            '{{ itemParameters }}' => $lines(fn (ResourceField $field): string => "        public {$field->phpType()} \${$field->name},"),
            '{{ itemArguments }}' => $lines(fn (ResourceField $field): string => "            {$field->name}: {$field->shown($record)},"),
            '{{ presented }}' => $lines(fn (ResourceField $field): string => "            '{$field->name}' => {$field->shown($record)},"),
            '{{ outputSchema }}' => $lines(fn (ResourceField $field): string => $field->outputSchema()),
            '{{ messages }}' => $lines(fn (ResourceField $field): string => $field->message()),
            '{{ createSchema }}' => $lines(fn (ResourceField $field): string => $field->schema(forUpdate: false)),
            '{{ updateSchema }}' => $lines(fn (ResourceField $field): string => $field->schema(forUpdate: true)),
            '{{ sample }}' => $list(fn (ResourceField $field): string => $field->sample()),
            '{{ titleLabel }}' => $fields[0]->label(),
            '{{ heads }}' => implode("\n", array_map(fn (ResourceField $field): string => "<TableHead className=\"px-4 py-3 font-medium max-sm:hidden\">{$field->label()}</TableHead>", $columns)),
            '{{ cells }}' => implode("\n", array_map(fn (ResourceField $field): string => $field->cell($record), $columns)),
            '{{ details }}' => implode("\n", array_map(fn (ResourceField $field): string => $field->detail($record, in_array($field, $columns, true)), array_slice($fields, 1))),
            '{{ columnCount }}' => (string) (count($columns) + 2),
            '{{ controls }}' => $lines(fn (ResourceField $field, int $key): string => $field->control($record, $key === 0)),
            '{{ textareaImport }}' => in_array('text', array_column($fields, 'type'), true) ? "import { Textarea } from '@/components/ui/textarea';\n" : '',
        ];
    }

    /**
     * Add the list's routes to the feature's own route file.
     */
    private function addRoutes(Filesystem $files, string $slug, string $feature, string $model): void
    {
        $path = base_path("routes/features/{$slug}.php");
        $contents = $files->exists($path) ? $files->get($path) : $files->get(__DIR__.'/../../../stubs/feature-routes.stub');
        $route = "    Route::resource('".Str::kebab(Str::plural($model))."', {$model}Controller::class)->only(['index', 'store', 'update', 'destroy']);\n";

        if (! str_contains($contents, "    //\n")) {
            $this->components->warn("routes/features/{$slug}.php has routes already; add this one yourself: ".trim($route));

            return;
        }

        $files->put($path, str_replace(
            ["use Illuminate\\Support\\Facades\\Route;\n", "    //\n"],
            ["use App\\Http\\Controllers\\{$feature}\\{$model}Controller;\nuse Illuminate\\Support\\Facades\\Route;\n", $route],
            $contents,
        ));
    }

    /**
     * Fill in the parts of the feature's rule file that follow from what was written.
     *
     * @param  array<string, string>  $names
     */
    private function describe(Filesystem $files, string $slug, array $names): void
    {
        $path = base_path(".ai/rules/features/{$slug}.md");
        $contents = $files->get($path);
        $sections = [
            '/^- Actions: none yet\.$/m' => '- Actions: `Create{{ Model }}Action`, `Update{{ Model }}Action`, `Delete{{ Model }}Action`.',
            '/^- Queries: none yet\.$/m' => '- Queries: `{{ Model }}ListQuery` (search, 10 to a page), `{{ Model }}FindQuery`.',
            '/^_None decided yet\..*$/m' => '- `viewAny`, `create`, `update`, and `delete` on `{{ Model }}Policy`: `{{ Enum }}::{{ Case }}`.',
            '/^_None listed yet\..*$/m' => '- `list_{{ snakes }}`, `create_{{ snake }}`, and `update_{{ snake }}` act at once; `delete_{{ snake }}` is consequential, so it asks for confirmation.',
        ];

        foreach ($sections as $from => $to) {
            $to = strtr($to, $names);
            $contents = (string) preg_replace_callback($from, fn (): string => $to, $contents);
        }

        $files->put($path, $contents);
    }
}
