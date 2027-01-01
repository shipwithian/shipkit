<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ReadsStringOptions;
use App\Support\Architecture\ProjectLayout;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

#[Signature('make:feature {name : The feature name in StudlyCase, such as Billing} {--model= : Its main model, when that is not the feature in the singular} {--mcp : Add the MCP tool folder, app/Mcp/Tools/{Name}, to a feature that already exists; a new feature gets one anyway} {--without-mcp : Leave the MCP tool folder out of a new feature}')]
#[Description('Scaffold a feature: its Actions, Queries, feature test, and MCP tool folders, its agent rule file, and its rules index row')]
class MakeFeatureCommand extends Command
{
    use ReadsStringOptions;

    /**
     * Folders every feature starts with.
     *
     * @var list<string>
     */
    private const array FOLDERS = ['app/Actions', 'app/Queries', 'tests/Feature'];

    public function handle(Filesystem $files): int
    {
        $feature = $this->stringOption('name') ?? '';

        if ($feature !== Str::studly($feature) || ! preg_match('/^[A-Z][A-Za-z0-9]*$/', $feature)) {
            $this->components->error('Feature names are StudlyCase, such as Billing. Did you mean ['.Str::studly($feature).']?');

            return self::FAILURE;
        }

        if (in_array($feature, ProjectLayout::PACKAGE_ACTION_FOLDERS, true)) {
            $this->components->error("{$feature} holds a package's own actions, not a feature. Name the feature after what it does.");

            return self::FAILURE;
        }

        if ($this->option('mcp') && $this->option('without-mcp')) {
            $this->components->error('Pass --mcp or --without-mcp, not both.');

            return self::FAILURE;
        }

        $slug = Str::kebab($feature);
        $exists = $files->isDirectory(base_path("app/Actions/{$feature}")) || $files->isDirectory(base_path("app/Queries/{$feature}")) || $files->exists(base_path(".ai/rules/features/{$slug}.md"));
        $hasTools = $files->isDirectory(base_path("app/Mcp/Tools/{$feature}"));

        if ($exists) {
            return $this->option('mcp') && ! $hasTools
                ? $this->addToolsToExistingFeature($files, $feature, $slug)
                : $this->featureExists($feature, $hasTools);
        }

        foreach (self::FOLDERS as $folder) {
            $this->ensureKeptDirectory($files, base_path("{$folder}/{$feature}"));
        }

        $withMcp = ! $this->option('without-mcp');
        $model = $this->stringOption('model') ?? Str::singular($feature);

        if ($withMcp) {
            $this->ensureKeptDirectory($files, base_path("app/Mcp/Tools/{$feature}"));
        }

        $paths = $this->ruleGlobs($feature, $model, $withMcp);

        $files->ensureDirectoryExists(base_path('.ai/rules/features'));
        $files->put(base_path(".ai/rules/features/{$slug}.md"), str_replace(
            ['{{ paths }}', '{{ feature }}', '{{ title }}'],
            [implode("\n", array_map(fn (string $path): string => "    - '{$path}'", $paths)), $feature, Str::headline($feature)],
            $files->get(__DIR__.'/../../../stubs/feature-rules.stub'),
        ));

        $this->addIndexRow($files, $paths, $slug);

        $files->ensureDirectoryExists(base_path('routes/features'));
        $files->put(base_path("routes/features/{$slug}.php"), $files->get(__DIR__.'/../../../stubs/feature-routes.stub'));

        $this->components->info("Created the {$feature} feature.");
        $this->components->bulletList([
            "Fill in .ai/rules/features/{$slug}.md with the feature's vocabulary and invariants as they emerge.",
            "Add writes as Actions in app/Actions/{$feature} and reads as Queries in app/Queries/{$feature}; list each one in the rule file.",
            'Put models in app/Models and guard their invariants with ensure...() methods called from guardCreate()/guardUpdate()/guardDelete(), using GuardsInvariants.',
            "Put web controllers and requests in app/Http/Controllers/{$feature} and app/Http/Requests/{$feature}.",
            "Add its routes to routes/features/{$slug}.php, which routes/web.php loads, and its sidebar item in resources/js/navigation/{$slug}.ts (the js rule).",
            "Create its permissions with `php artisan make:feature-permissions {$feature} 'manage ... resource'`, which also gets them into production.",
            $withMcp
                ? "Put MCP tools in app/Mcp/Tools/{$feature}, where the server finds them, with `php artisan make:mcp-tool {$feature}/{Name}Tool`, and follow the mcp rule."
                : "If users would act on this feature through an AI client, run `php artisan make:feature {$feature} --mcp` to add its tool folder.",
            'ShipKit\'s architecture checks already cover the new feature. Delete a folder\'s .gitkeep once it holds a class.',
        ]);

        return self::SUCCESS;
    }

    /**
     * What loads a new feature's rule: its own folders, and its main model, policy, and pages.
     *
     * @return list<string>
     */
    private function ruleGlobs(string $feature, string $model, bool $withMcp): array
    {
        $pages = Str::kebab(Str::plural($model));

        return [
            "app/Actions/{$feature}/**",
            "app/Queries/{$feature}/**",
            ...($withMcp ? ["app/Mcp/Tools/{$feature}/**"] : []),
            "app/Http/Controllers/{$feature}/**",
            "app/Http/Requests/{$feature}/**",
            "app/Http/Props/{$feature}/**",
            "resources/js/pages/{$pages}/**",
            "app/Models/{$model}.php",
            "app/Policies/{$model}Policy.php",
        ];
    }

    private function featureExists(string $feature, bool $hasTools): int
    {
        $this->components->error("The {$feature} feature already exists.".($hasTools ? '' : " To give it MCP tools, run `php artisan make:feature {$feature} --mcp`."));

        return self::FAILURE;
    }

    /**
     * Give a feature that exists its MCP tool folder, its rule file's tool path, and its index row's tool glob.
     */
    private function addToolsToExistingFeature(Filesystem $files, string $feature, string $slug): int
    {
        $this->addToolFolder($files, $feature, $slug);

        $this->components->info("Added MCP tools to the {$feature} feature.");
        $this->components->bulletList([
            "Put MCP tools in app/Mcp/Tools/{$feature}, where the server finds them, with `php artisan make:mcp-tool {$feature}/{Name}Tool`, and follow the mcp rule.",
            "List each tool in .ai/rules/features/{$slug}.md.",
        ]);

        return self::SUCCESS;
    }

    private function addToolFolder(Filesystem $files, string $feature, string $slug): void
    {
        $this->ensureKeptDirectory($files, base_path("app/Mcp/Tools/{$feature}"));

        $glob = "app/Mcp/Tools/{$feature}/**";
        $this->addGlobToRuleFile($files, $slug, $glob);
        $this->addGlobToIndexRow($files, $slug, $glob);
    }

    private function ensureKeptDirectory(Filesystem $files, string $path): void
    {
        $files->ensureDirectoryExists($path);
        $files->put("{$path}/.gitkeep", '');
    }

    /**
     * Add a path to the `paths:` front matter of the feature's rule file, so the rule loads for it.
     */
    private function addGlobToRuleFile(Filesystem $files, string $slug, string $glob): void
    {
        $path = base_path(".ai/rules/features/{$slug}.md");

        if (! $files->exists($path)) {
            $this->components->warn("There is no .ai/rules/features/{$slug}.md; add '{$glob}' to the paths of the feature's rule file.");

            return;
        }

        $contents = $files->get($path);

        if (str_contains($contents, "'{$glob}'") || ! preg_match('/\A(---\n.*?)(\n---\n)/s', $contents, $match)) {
            return;
        }

        $files->put($path, $match[1]."\n    - '{$glob}'".substr($contents, strlen($match[1])));
    }

    /**
     * Add a glob to the first cell of the feature's row in the rules index.
     */
    private function addGlobToIndexRow(Filesystem $files, string $slug, string $glob): void
    {
        $indexPath = base_path('.ai/rules/index.md');
        $lines = explode("\n", $files->get($indexPath));
        $key = collect($lines)->keys()->first(fn (int $key): bool => str_starts_with($lines[$key], '|') && str_contains($lines[$key], ".ai/rules/features/{$slug}.md"));

        if ($key === null) {
            $this->components->warn("There is no row for .ai/rules/features/{$slug}.md in .ai/rules/index.md; add '{$glob}' to the row for the feature.");

            return;
        }

        $cells = array_map(trim(...), array_slice(explode('|', $lines[$key]), 1, 2));

        if (str_contains($cells[0], $glob)) {
            return;
        }

        $cells[0] .= ", {$glob}";

        $lines[$key] = "| {$cells[0]} | {$cells[1]} |";

        $files->put($indexPath, implode("\n", $lines));
    }

    /**
     * Insert the feature's row after the last feature row in the rules index.
     *
     * @param  list<string>  $globs
     */
    private function addIndexRow(Filesystem $files, array $globs, string $slug): void
    {
        $indexPath = base_path('.ai/rules/index.md');
        $lines = explode("\n", $files->get($indexPath));

        $row = '| '.implode(', ', $globs)." | .ai/rules/features/{$slug}.md |";

        $insertAfter = collect($lines)
            ->keys()
            ->filter(fn (int $key): bool => str_contains($lines[$key], '.ai/rules/features/'))
            ->last();

        array_splice($lines, $insertAfter === null ? count($lines) : $insertAfter + 1, 0, [$row]);

        $files->put($indexPath, implode("\n", $lines));
    }
}
