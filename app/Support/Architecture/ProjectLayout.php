<?php

namespace App\Support\Architecture;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * Where a ShipKit project keeps its code, read from the project itself instead of assumed.
 *
 * Works before the application boots, because Pest evaluates `arch()` expectations when it loads a
 * test file. The application namespace comes from the project's PSR-4 mapping for `app/`, and the
 * project's ShipKit settings come straight from `config/shipkit.php`.
 */
class ProjectLayout
{
    /**
     * Frontend paths that hold generated code, which the frontend checks do not read.
     *
     * @var list<string>
     */
    public const array GENERATED_FRONTEND_PATHS = ['resources/js/actions/', 'resources/js/routes/', 'resources/js/wayfinder/', 'resources/js/types/generated.ts'];

    /**
     * Folders under `app/Actions` whose classes a package names and shapes, such as Fortify's actions.
     *
     * @var list<string>
     */
    public const array PACKAGE_ACTION_FOLDERS = ['Fortify'];

    /** A class that extends Laravel MCP's Tool, whatever it is named. */
    private const string TOOL_CLASS_PATTERN = '/\bclass\s+(\w+)\s+extends\s+(?:\\\\?[\w\\\\]*\\\\)?Tool\b/';

    private static ?self $current = null;

    private ?string $appNamespace = null;

    /**
     * @var array<string, mixed>|null
     */
    private ?array $config = null;

    public function __construct(private readonly string $basePath) {}

    /**
     * The layout of the project whose `vendor/` directory loaded ShipKit.
     */
    public static function current(): self
    {
        return self::$current ??= new self(Application::inferBasePath());
    }

    public function path(string $path = ''): string
    {
        return rtrim($this->basePath.'/'.ltrim($path, '/'), '/');
    }

    /**
     * The application's root namespace, such as `App\`.
     */
    public function appNamespace(): string
    {
        return $this->appNamespace ??= $this->resolveAppNamespace();
    }

    public function appPath(string $path = ''): string
    {
        return $this->path('app'.($path === '' ? '' : '/'.$path));
    }

    /**
     * The namespace under the application namespace for a path below `app/`, such as `Http\Controllers`.
     */
    public function appNamespaceFor(string $path): string
    {
        return $this->appNamespace().str_replace('/', '\\', trim($path, '/'));
    }

    /**
     * The features: one folder each under `app/Actions` or `app/Queries`, except folders a package
     * names, such as Fortify's actions.
     *
     * @return list<string>
     */
    public function features(): array
    {
        $folders = [
            ...(glob($this->appPath('Actions/*'), GLOB_ONLYDIR) ?: []),
            ...(glob($this->appPath('Queries/*'), GLOB_ONLYDIR) ?: []),
        ];

        $features = array_values(array_unique(array_diff(array_map(basename(...), $folders), self::PACKAGE_ACTION_FOLDERS)));
        sort($features);

        return $features;
    }

    /**
     * Namespaces of the features' `Actions` or `Queries` folders that exist, across every feature or within one.
     *
     * @return list<string>
     */
    public function featureNamespaces(string $folder, ?string $onlyFeature = null): array
    {
        $namespaces = [];

        foreach ($onlyFeature === null ? $this->features() : [$onlyFeature] as $feature) {
            if (is_dir($this->appPath("{$folder}/{$feature}"))) {
                $namespaces[] = $this->appNamespaceFor("{$folder}/{$feature}");
            }
        }

        return $namespaces;
    }

    /**
     * Classes outside Laravel's standard folder for their kind, each with the folder it belongs in:
     * an `app/Domain` folder, an Action outside `app/Actions/{Feature}`, a Query outside
     * `app/Queries/{Feature}`, an MCP tool outside `app/Mcp/Tools/{Feature}`, or an Eloquent model
     * outside `app/Models`.
     *
     * @return list<string>
     */
    public function misplacedClasses(): array
    {
        $violations = [];

        if (is_dir($this->appPath('Domain'))) {
            $violations[] = "app/Domain exists. ShipKit uses Laravel's standard folders: Actions in app/Actions/{Feature}, Queries in app/Queries/{Feature}, models in app/Models, policies in app/Policies, exceptions in app/Exceptions";
        }

        foreach ($this->phpFiles('app') as $path) {
            $relative = substr($path, strlen($this->path()) + 1);
            $name = basename($path, '.php');
            $inActions = str_starts_with($relative, 'app/Actions/');
            $inQueries = str_starts_with($relative, 'app/Queries/');

            if (str_ends_with($name, 'Action') && ! $inActions) {
                $violations[] = "{$relative}: an Action lives in app/Actions/{Feature}";
            }

            if (str_ends_with($name, 'Query') && ! $inQueries) {
                $violations[] = "{$relative}: a Query lives in app/Queries/{Feature}";
            }

            if (($inActions || $inQueries) && substr_count($relative, '/') < 3) {
                $violations[] = "{$relative}: group it by feature, in app/".($inActions ? 'Actions' : 'Queries').'/{Feature}';
            }

            $inTools = str_starts_with($relative, 'app/Mcp/Tools/');

            if (! $inTools && (str_ends_with($name, 'Tool') || preg_match(self::TOOL_CLASS_PATTERN, (string) file_get_contents($path)))) {
                $violations[] = "{$relative}: an MCP tool lives in app/Mcp/Tools/{Feature}";
            }

            if ($inTools && substr_count($relative, '/') < 4) {
                $violations[] = "{$relative}: group it by feature, in app/Mcp/Tools/{Feature}";
            }

            if (! str_starts_with($relative, 'app/Models/') && $this->declaresModel($path)) {
                $violations[] = "{$relative}: an Eloquent model lives in app/Models";
            }
        }

        return $violations;
    }

    /**
     * MCP tools that break the conventions in the `mcp` rule, each with what to change. A tool is any
     * class in `app/Mcp/Tools` that extends `Tool`. It must be named `{Name}Tool`, declare a
     * snake_case `#[Name]`, a `#[Title]`, and `#[IsReadOnly]` or `#[IsDestructive]` explicitly (MCP
     * clients treat an unannotated tool as destructive), be registered in a server under
     * `app/Mcp/Servers` (listed in it, or discovered by one from `app/Mcp/Tools/{Feature}`), authorize before anything else, reach no `DB` and query no model, declare an
     * output schema, and, when destructive, confirm before acting. A tool registered in a server
     * marked `#[ForGuests]` must be `#[IsReadOnly]`.
     *
     * The check does not see whether arguments use the shared validation rules, whether the result
     * lists its fields one by one, or whether a tool takes the acting user from its arguments; the
     * `mcp` rule says so, and review covers them.
     *
     * @return list<string>
     */
    public function toolConventionViolations(): array
    {
        $violations = [];
        $serverSources = array_map(fn (string $path): string => $this->withoutComments((string) file_get_contents($path)), $this->phpFiles('app/Mcp/Servers'));
        $servers = implode("\n", $serverSources);
        $guestTools = [];
        $discovers = str_contains($servers, '->discoveredTools()');

        foreach ($serverSources as $server) {
            if (preg_match('/#\[ForGuests\b/', $server) && preg_match('/\$tools\s*=\s*\[(.*?)\]/s', $server, $list)) {
                preg_match_all('/(\w+)::class/', $list[1], $registered);
                $guestTools = [...$guestTools, ...$registered[1]];
            }
        }

        foreach ($this->phpFiles('app/Mcp/Tools') as $path) {
            $relative = substr($path, strlen($this->path()) + 1);
            $code = $this->withoutComments((string) file_get_contents($path));

            if (! preg_match(self::TOOL_CLASS_PATTERN, $code, $class)) {
                continue;
            }

            $class = $class[1];

            if (! str_ends_with($class, 'Tool')) {
                $violations[] = "{$relative}: name the tool class {$class}Tool";
            }

            if (! preg_match("/#\\[Name\\('([^']*)'\\)\\]/", $code, $name) || ! preg_match('/^[a-z][a-z0-9]*(?:_[a-z0-9]+)*$/', $name[1])) {
                $violations[] = "{$relative}: declare a snake_case #[Name('show_my_profile')], so AI clients see a stable tool name";
            }

            if (! str_contains($code, '#[Title(')) {
                $violations[] = "{$relative}: declare a #[Title('Show my profile')] for people reading the tool list";
            }

            if (! preg_match('/#\[Is(?:ReadOnly|Destructive)\b/', $code)) {
                $violations[] = "{$relative}: declare #[IsReadOnly] or #[IsDestructive(true|false)] explicitly; MCP clients treat a tool with neither as destructive";
            }

            if (in_array($class, $guestTools, true) && ! preg_match('/#\[IsReadOnly(?!\(\s*false)/', $code)) {
                $violations[] = "{$relative}: {$class} is registered in a server marked #[ForGuests]; a tool for signed-out visitors must be #[IsReadOnly]";
            }

            // A server that discovers tools offers each one at this path without naming it.
            $discovered = $discovers && preg_match('#^app/Mcp/Tools/[^/]+/[^/]+Tool\.php$#', $relative);

            if (! $discovered && ! str_contains($servers, "{$class}::class")) {
                $violations[] = "{$relative}: register {$class} in a server under app/Mcp/Servers, or no AI client can call it";
            }

            $handle = preg_match('/function\s+handle\s*\(.*?\{(.*?)\n    \}/s', $code, $match) ? $match[1] : '';

            if (! preg_match('/Gate::forUser\([^;]*?\)->authorize\(/', $handle, $found, PREG_OFFSET_CAPTURE)) {
                $violations[] = "{$relative}: call Gate::forUser(\$user)->authorize() in handle(); Gate::inspect() never throws and a plain Gate::authorize() does not name the user";
            } elseif (preg_replace('/\s+/', '', substr($handle, 0, $found[0][1])) !== '' && preg_replace('/\s+/', '', substr($handle, 0, $found[0][1])) !== '$user=$request->user();') {
                $violations[] = "{$relative}: authorize before anything else in handle(); only `\$user = \$request->user();` may come first";
            }

            if (preg_match('/\bDB::|use Illuminate\\\\Support\\\\Facades\\\\DB;/', $code)) {
                $violations[] = "{$relative}: uses DB; read through a Query object and write through an Action";
            }

            preg_match_all('/^use ([\w\\\\]+);$/m', $code, $imports);

            foreach ($imports[1] as $import) {
                if (! class_exists($import) || ! is_subclass_of($import, Model::class)) {
                    continue;
                }

                $model = substr((string) strrchr('\\'.$import, '\\'), 1);

                if (preg_match("/\\b{$model}::(?!class\\b)(?![A-Z][A-Z0-9_]*\\b)\\w+/", $code, $call)) {
                    $violations[] = "{$relative}: {$call[0]} queries the {$model} model; read through a Query object and write through an Action";
                }
            }

            if (preg_match('/\\\\?[\w\\\\]*\\\\Models\\\\\w+::(?!class\b)(?![A-Z][A-Z0-9_]*\b)\w+/', $code, $call)) {
                $violations[] = "{$relative}: {$call[0]} queries a model; read through a Query object and write through an Action";
            }

            if (! str_contains($code, 'function outputSchema(')) {
                $violations[] = "{$relative}: declare outputSchema() so AI clients can parse the result";
            }

            if (preg_match('/#\[IsDestructive(?!\(\s*false)/', $code) && (! str_contains($code, 'ConsequentialActionConfirmation') || ! str_contains($code, '->confirmBeforeActing('))) {
                $violations[] = "{$relative}: a destructive tool confirms before acting; type-hint ConsequentialActionConfirmation in handle() and run the action through confirmBeforeActing()";
            }
        }

        return $violations;
    }

    /**
     * Actions and Queries that no MCP tool uses and `shipkit.architecture.without_mcp_tool` does
     * not list, so whatever a signed-in user can do in the web app, an AI client acting as them can
     * do too, or the project records why not. An entry needs a reason and names an Action or Query
     * that still has no tool.
     *
     * A tool uses a class when its source names it in full, as an import does. The check does not
     * see a page action with no Action or Query behind it, such as one Fortify handles, nor whether
     * the tool offers all that the page does.
     *
     * @return list<string>
     */
    public function mcpParityViolations(): array
    {
        $tools = implode("\n", array_map(fn (string $path): string => $this->withoutComments((string) file_get_contents($path)), $this->phpFiles('app/Mcp/Tools')));
        $reasons = (array) $this->config('architecture.without_mcp_tool', []);
        $useCases = [];
        $violations = [];

        foreach ($this->features() as $feature) {
            foreach (['Actions', 'Queries'] as $folder) {
                foreach ($this->phpFiles("app/{$folder}/{$feature}") as $path) {
                    $relative = $this->relativePath($path);
                    $useCases[] = $relative;
                    $used = preg_match('/'.preg_quote($this->classForAppFile($path), '/').'(?![\w\\\\])/', $tools) === 1;
                    $listed = array_key_exists($relative, $reasons);

                    if (! $used && ! $listed) {
                        $violations[] = "{$relative}: no MCP tool uses it; add one in app/Mcp/Tools/{$feature}, or record why not in shipkit.architecture.without_mcp_tool";
                    } elseif ($used && $listed) {
                        $violations[] = "{$relative}: an MCP tool uses it now; remove it from shipkit.architecture.without_mcp_tool";
                    }
                }
            }
        }

        foreach ($reasons as $relative => $reason) {
            if (! in_array($relative, $useCases, true)) {
                $violations[] = "{$relative}: listed in shipkit.architecture.without_mcp_tool, but there is no such Action or Query; remove the entry";
            } elseif (! is_string($reason) || trim($reason) === '') {
                $violations[] = "{$relative}: say in shipkit.architecture.without_mcp_tool why no MCP tool uses it";
            }
        }

        return $violations;
    }

    /**
     * PHP source without its comments, so a comment cannot satisfy or trip a convention check.
     */
    private function withoutComments(string $php): string
    {
        return implode('', array_map(
            fn (mixed $token): string => is_array($token) ? (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $token[1]) : $token,
            token_get_all($php),
        ));
    }

    /**
     * Whether a file below `app/` declares an Eloquent model, by its loaded class or, for a class
     * the autoloader cannot reach, by what it extends.
     */
    private function declaresModel(string $path): bool
    {
        $class = $this->classForAppFile($path);

        if (class_exists($class)) {
            return is_subclass_of($class, Model::class);
        }

        return $this->extendsAnyOf((string) file_get_contents($path), ['Model', 'Pivot', 'MorphPivot', 'Authenticatable']);
    }

    /**
     * Whether PHP source declares a class extending one of these short class names, with or
     * without a namespace before it.
     *
     * @param  list<string>  $classes
     */
    private function extendsAnyOf(string $source, array $classes): bool
    {
        return (bool) preg_match('/\bextends\s+\\\\?(?:[\w\\\\]*\\\\)?(?:'.implode('|', $classes).')\b/', $source);
    }

    /**
     * A write or a side effect: saving, changing, or deleting a model or its relations, sending a
     * notification or mail, a password reset link, or dispatching an event or a job (`Job::dispatch()`,
     * `dispatchSync()`, `dispatch()`, `dispatch_sync()`).
     */
    private const string SIDE_EFFECT_PATTERN = '/->(?:save|update|delete|create|forceDelete|forceFill|attach|sync|detach|notify)\(|\b(?:Mail|Notification)::\w+|\bPassword::broker\b|\b\w+::dispatch\w*\(|(?<![\w>:$])(?:event|dispatch|dispatch_sync)\(/';

    /**
     * Places where controllers and MCP tools write or cause a side effect themselves instead of
     * calling one Action. Files in `shipkit.architecture.delivery_side_effects` are skipped.
     *
     * @return list<string>
     */
    public function deliverySideEffectViolations(): array
    {
        /** @var array<string, string> $exceptions */
        $exceptions = (array) $this->config('architecture.delivery_side_effects', []);
        $violations = [];

        foreach ([...$this->phpFiles('app/Http/Controllers'), ...$this->phpFiles('app/Mcp/Tools')] as $path) {
            $relative = $this->relativePath($path);

            if (array_key_exists($relative, $exceptions)) {
                continue;
            }

            if (preg_match_all(self::SIDE_EFFECT_PATTERN, $this->withoutComments((string) file_get_contents($path)), $matches)) {
                foreach (array_unique($matches[0]) as $match) {
                    $violations[] = "{$relative}: {$match} (a controller or tool writes and causes side effects through one Action; move it into app/Actions/{Feature})";
                }
            }
        }

        return $violations;
    }

    /**
     * Places where a Query object writes or causes a side effect: the writes and side effects a
     * controller may not cause, plus dispatching a job and writing the cache. A Query only reads.
     *
     * @return list<string>
     */
    public function queryWriteViolations(): array
    {
        $violations = [];

        foreach ($this->features() as $feature) {
            foreach ($this->phpFiles("app/Queries/{$feature}") as $path) {
                $source = $this->withoutComments((string) file_get_contents($path));
                preg_match_all(self::SIDE_EFFECT_PATTERN, $source, $writes);
                preg_match_all('/\bCache::(?:put|add|forever|forget|flush|increment|decrement|remember\w*)\(/', $source, $cacheWrites);

                foreach (array_unique([...$writes[0], ...$cacheWrites[0]]) as $match) {
                    $violations[] = "{$this->relativePath($path)}: {$match} (a Query only reads; move the write into an Action)";
                }
            }
        }

        return $violations;
    }

    /**
     * Actions and Queries that break their shape: one public `handle()` (and a constructor), and,
     * when `handle()` takes a user, the first one is the acting user, named `$actor`. Shared
     * helpers belong on a model scope or a service, never as a second public method another
     * class calls.
     *
     * @return list<string>
     */
    public function useCaseShapeViolations(): array
    {
        $violations = [];

        foreach ($this->features() as $feature) {
            foreach ([...$this->phpFiles("app/Actions/{$feature}"), ...$this->phpFiles("app/Queries/{$feature}")] as $path) {
                $source = $this->withoutComments((string) file_get_contents($path));
                $relative = $this->relativePath($path);

                preg_match_all('/\bpublic\s+(?:static\s+)?function\s+(\w+)\s*\(/', $source, $methods);

                foreach (array_diff($methods[1], ['handle', '__construct']) as $method) {
                    $violations[] = "{$relative}: public {$method}() (an Action or Query has one public method, handle(); move a shared helper to a model scope or a service in app/Services)";
                }

                if (preg_match('/function\s+handle\s*(\((?:[^()]++|(?1))*\))/', $source, $handle)
                    && preg_match('/(?:^|[,(|?\s])\\\\?(?:[\w\\\\]*\\\\)?User\s+\$(\w+)/', $handle[1], $user)
                    && $user[1] !== 'actor') {
                    $violations[] = "{$relative}: handle(User \${$user[1]}) (name the acting user \$actor, the controller's \$request->user())";
                }
            }
        }

        return $violations;
    }

    /**
     * Controller `index()` actions that render an Inertia page from Query objects none of which
     * returns a paginator, so the list loads every row. A page may use other Queries too, such as
     * the options of a filter, as long as its main list paginates. Controllers in
     * `shipkit.architecture.unpaginated_index_pages` are skipped.
     *
     * @return list<string>
     */
    public function unpaginatedIndexViolations(): array
    {
        /** @var array<string, string> $exceptions */
        $exceptions = (array) $this->config('architecture.unpaginated_index_pages', []);
        $violations = [];

        foreach ($this->phpFiles('app/Http/Controllers') as $path) {
            $relative = $this->relativePath($path);
            $source = $this->withoutComments((string) file_get_contents($path));

            if (array_key_exists($relative, $exceptions)
                || ! preg_match('/function\s+index\s*\((.*?)\)\s*:[^{]*\{(.*?)(?=\n    (?:public|protected|private)\s+function|\n}\s*$)/s', $source, $index)
                || ! str_contains($index[2], 'Inertia::render(')) {
                continue;
            }

            preg_match_all('/\b(\w+Query)\s+\$\w+/', $index[1], $queries);

            if ($queries[1] === []) {
                continue;
            }

            preg_match_all('/^use\s+([\w\\\\]+)\s*;/m', $source, $imports);
            $paginates = false;

            foreach ($queries[1] as $query) {
                $class = collect($imports[1])->first(fn (string $import): bool => class_basename($import) === $query);
                $file = $class === null ? null : $this->path('app/'.str_replace('\\', '/', Str::after($class, $this->appNamespace())).'.php');

                if ($file !== null && is_file($file)
                    && preg_match('/function\s+handle\s*\([^)]*\)\s*:\s*\??([\w\\\\|]+)/', (string) file_get_contents($file), $returns)
                    && preg_match('/\b(?:LengthAwarePaginator|Paginator|CursorPaginator)\b/', $returns[1])) {
                    $paginates = true;
                }
            }

            if (! $paginates) {
                $violations[] = "{$relative}: index() lists ".implode(', ', $queries[1]).' without a paginator (return ->paginate(25)->withQueryString() from the list Query, as UserRoleListQuery does)';
            }
        }

        return $violations;
    }

    /**
     * Models in `app/Models` without a factory: each one, other than a pivot, uses `HasFactory`
     * and has `database/factories/{Model}Factory.php`, so tests build it the same way. Models in
     * `shipkit.architecture.models_without_factories` are skipped.
     *
     * @return list<string>
     */
    public function modelsWithoutFactories(): array
    {
        /** @var array<string, string> $exceptions */
        $exceptions = (array) $this->config('architecture.models_without_factories', []);
        $violations = [];

        foreach ($this->phpFiles('app/Models') as $path) {
            $relative = $this->relativePath($path);
            $source = $this->withoutComments((string) file_get_contents($path));
            $model = pathinfo($path, PATHINFO_FILENAME);

            if (array_key_exists($relative, $exceptions)
                || ! preg_match('/^\s*(?:final\s+|abstract\s+)*class\s+'.$model.'\b/m', $source)
                || preg_match('/^\s*abstract\s+class\b/m', $source)
                || $this->extendsAnyOf($source, ['Pivot', 'MorphPivot'])) {
                continue;
            }

            if (! preg_match('/\buse\s+[^;]*\bHasFactory\b/', $source)) {
                $violations[] = "{$relative}: uses no HasFactory (add `use HasFactory;` and database/factories/{$model}Factory.php)";
            }

            if (! is_file($this->path("database/factories/{$model}Factory.php"))) {
                $violations[] = "{$relative}: has no database/factories/{$model}Factory.php (create it with php artisan make:factory {$model}Factory --model={$model})";
            }
        }

        return $violations;
    }

    /**
     * Exceptions that name more than one broken rule through static constructors. Each broken
     * rule is its own class in `app/Exceptions`, named for the rule, so a test, a log, or an AI
     * client can tell which rule failed.
     *
     * @return list<string>
     */
    public function exceptionShapeViolations(): array
    {
        $violations = [];

        foreach ($this->phpFiles('app/Exceptions') as $path) {
            if (preg_match_all('/\bpublic\s+static\s+function\s+(\w+)\s*\(/', $this->withoutComments((string) file_get_contents($path)), $methods)) {
                foreach ($methods[1] as $method) {
                    $violations[] = "{$this->relativePath($path)}: static {$method}() (give each broken rule its own exception class, named for the rule)";
                }
            }
        }

        return $violations;
    }

    /**
     * Inertia props that format a date for display on the server. Props send dates as ISO 8601
     * strings, as API resources do, and the page formats them in the reader's locale and time
     * zone, so a date has one shape everywhere it leaves the application.
     *
     * @return list<string>
     */
    public function propDateViolations(): array
    {
        $violations = [];

        foreach ($this->phpFiles('app/Http/Props') as $path) {
            if (preg_match_all('/->\s*(diffForHumans|isoFormat|toFormattedDateString|toDayDateTimeString)\s*\(/', $this->withoutComments((string) file_get_contents($path)), $calls)) {
                foreach (array_unique($calls[1]) as $call) {
                    $violations[] = "{$this->relativePath($path)}: {$call}() (send the date with toIso8601String() and format it on the page)";
                }
            }
        }

        return $violations;
    }

    /**
     * A project file's path relative to the project root.
     */
    private function relativePath(string $path): string
    {
        return ltrim(substr($path, strlen($this->path())), '/');
    }

    /**
     * Places where Actions, Queries, models, policies, exceptions, services, jobs, listeners,
     * notifications, console commands, and MCP support classes read the request's user or
     * state instead of taking the acting user as a parameter: `auth()`, `Auth::user()`,
     * `request()`, `session()`, and a Pennant check against the default scope, which is the
     * signed-in user, instead of `Feature::for($actor)`.
     *
     * @return list<string>
     */
    public function ambientStateViolations(): array
    {
        $violations = [];
        $folders = [
            ...array_map(fn (string $feature): string => "app/Actions/{$feature}", $this->features()),
            ...array_map(fn (string $feature): string => "app/Queries/{$feature}", $this->features()),
            'app/Models',
            'app/Policies',
            'app/Exceptions',
            'app/Services',
            'app/Jobs',
            'app/Listeners',
            'app/Notifications',
            'app/Console',
            'app/Mcp/Support',
        ];

        foreach ($folders as $folder) {
            foreach ($this->phpFiles($folder) as $path) {
                $source = $this->withoutComments((string) file_get_contents($path));

                if (preg_match_all('/\bauth\(|\bAuth::(?:user|id|check|guest|hasUser)\b|\brequest\(|\bsession\(/', $source, $matches)) {
                    foreach ($matches[0] as $match) {
                        $violations[] = "{$path}: {$match} (take the acting user as a `User \$actor` parameter; the controller passes \$request->user())";
                    }
                }

                if (preg_match_all('/\bFeature::(?!for\b|globally\b|name\b|define\b|discover\b|purge\b|flushCache\b|activateForEveryone\b|deactivateForEveryone\b)\w+/', $source, $matches)) {
                    foreach ($matches[0] as $match) {
                        $violations[] = "{$path}: {$match} (check flags for the acting user: Feature::for(\$actor)->active(...))";
                    }
                }
            }
        }

        return $violations;
    }

    /**
     * Flags that break ShipKit's flag conventions: each class in `app/Flags` extends
     * `App\Support\Flags\Flag`, so it starts off and switches with `shipkit:flag`; has a
     * `#[Name]`, the key pages read it by; and is named in at least one test under `tests/`, so
     * the work behind it is tested before it ships.
     *
     * @return list<string>
     */
    public function flagViolations(): array
    {
        $flags = $this->phpFiles('app/Flags');
        $violations = array_map(
            fn (string $path): string => substr($path, strlen($this->path()) + 1).' is a Pennant feature outside app/Flags. Move it to app/Flags as a class extending App\\Support\\Flags\\Flag',
            $this->phpFiles('app/Features'),
        );

        if ($flags === []) {
            return $violations;
        }

        $tests = implode("\n", array_map(fn (string $path): string => $this->withoutComments((string) file_get_contents($path)), $this->phpFiles('tests')));

        foreach ($flags as $path) {
            $relative = substr($path, strlen($this->path()) + 1);
            $class = basename($path, '.php');

            if (! $this->extendsAnyOf($this->withoutComments((string) file_get_contents($path)), ['Flag'])) {
                $violations[] = "{$relative} must extend App\\Support\\Flags\\Flag, so it starts off and switches with php artisan shipkit:flag";
            }

            if (! preg_match('/#\[Name\(\s*[\'"][a-z0-9]+(?:-[a-z0-9]+)*[\'"]\s*\)\]/', (string) file_get_contents($path))) {
                $violations[] = "{$relative} needs a kebab-case #[Name('...')] attribute (Laravel\\Pennant\\Attributes\\Name): pages read the flag by that name, as flags['name']";
            }

            if (! preg_match('/\b'.preg_quote($class, '/').'\b/', $tests)) {
                $violations[] = "{$relative} is not named in any test under tests/. Test the work behind it with the flag on and off: Feature::for(\$user)->activate({$class}::class)";
            }
        }

        return $violations;
    }

    /**
     * Every PHP file below a project directory, or none when it does not exist.
     *
     * @return list<string>
     */
    public function phpFiles(string $directory): array
    {
        $path = $this->path($directory);

        if (! is_dir($path)) {
            return [];
        }

        $files = [];

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }

    /**
     * The shadcn/ui primitive that replaces each hand-built element, by tag; `input` depends on its type.
     */
    public const array PRIMITIVE_FOR_ELEMENT = [
        'button' => ['Button', 'button'],
        'input' => ['Input', 'input'],
        'label' => ['Label', 'label'],
        'select' => ['Select', 'select'],
        'textarea' => ['Textarea', 'textarea'],
        'table' => ['Table', 'table'],
        'dialog' => ['Dialog', 'dialog'],
    ];

    /**
     * Hand-built HTML elements in the project's screens where a shadcn/ui primitive belongs: a
     * button, input, label, select, textarea, table, or dialog outside `components/ui`, each with
     * the primitive to use and, when the project does not have it yet, the command that adds it.
     * A hidden form field is allowed; it has no look. Files listed in
     * `shipkit.architecture.raw_element_exceptions` are skipped.
     *
     * @return list<string>
     */
    public function rawElementViolations(): array
    {
        /** @var array<string, string> $exceptions */
        $exceptions = (array) $this->config('architecture.raw_element_exceptions', []);
        $violations = [];

        foreach ($this->frontendFiles() as $relative) {
            if (! str_ends_with($relative, '.tsx') || str_starts_with($relative, 'resources/js/components/ui/') || array_key_exists($relative, $exceptions)) {
                continue;
            }

            $source = $this->withoutScriptComments((string) file_get_contents($this->path($relative)));
            preg_match_all('/(?<![\w.$])<(button|input|label|select|textarea|table|dialog)(?=[\s>\/])([^<>]*?)\/?>/s', $source, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

            foreach ($matches as $match) {
                $element = $match[1][0];
                $attributes = $match[2][0];
                [$primitive, $file] = self::PRIMITIVE_FOR_ELEMENT[$element];

                if ($element === 'input') {
                    $type = preg_match('/\btype=["\'](\w+)["\']/', $attributes, $typeMatch) ? $typeMatch[1] : 'text';

                    if ($type === 'hidden') {
                        continue;
                    }

                    [$primitive, $file] = match ($type) {
                        'checkbox' => ['Checkbox', 'checkbox'],
                        'radio' => ['RadioGroup', 'radio-group'],
                        default => [$primitive, $file],
                    };
                }

                $line = substr_count(substr($source, 0, $match[0][1]), "\n") + 1;
                $missing = is_file($this->path("resources/js/components/ui/{$file}.tsx")) ? '' : " (add it with `npx shadcn@latest add {$file}`)";
                $violations[] = "{$relative}:{$line}: <{$element}> is hand-built; use {$primitive} from @/components/ui/{$file}{$missing}";
            }
        }

        return $violations;
    }

    /**
     * Edit and create dialogs (`pages/{feature}/partials/edit-*.tsx` and `create-*.tsx`, as the `js`
     * rule names them) whose form never reads `isDirty`, so their save button can submit a form
     * nobody changed. Delete dialogs and other files are left alone: deleting is an action, not
     * an edit.
     *
     * @return list<string>
     */
    public function formsSubmittingWithoutChanges(): array
    {
        $violations = [];

        foreach ($this->frontendFiles() as $relative) {
            if (! preg_match('#^resources/js/pages/.+/partials/(edit|create)-[^/]+\.tsx$#', $relative)) {
                continue;
            }

            $source = $this->withoutScriptComments((string) file_get_contents($this->path($relative)));

            if (preg_match('/<Form\b|\buseForm\s*[<(]/', $source) && ! str_contains($source, 'isDirty')) {
                $violations[] = "{$relative}: its save button can submit an unchanged form; disable it with `processing || !isDirty` (or `form.isDirty` with useForm)";
            }
        }

        return $violations;
    }

    /**
     * File inputs built straight from `Input` instead of `FileDropzone`, which adds drag and drop,
     * paste, previews, and refusals a person can read.
     *
     * @return list<string>
     */
    public function bareFileInputViolations(): array
    {
        $violations = [];

        foreach ($this->frontendFiles() as $relative) {
            if (! str_ends_with($relative, '.tsx') || str_starts_with($relative, 'resources/js/components/ui/') || $relative === 'resources/js/components/file-dropzone.tsx') {
                continue;
            }

            $source = $this->withoutScriptComments((string) file_get_contents($this->path($relative)));
            preg_match_all('/<Input\s(?:(?!\/>|<).)*?\btype=\{?["\']file["\']/s', $source, $matches, PREG_OFFSET_CAPTURE);

            foreach ($matches[0] as [, $offset]) {
                $line = substr_count(substr($source, 0, $offset), "\n") + 1;
                $violations[] = "{$relative}:{$line}: a bare file input; use FileDropzone from @/components/file-dropzone";
            }
        }

        return $violations;
    }

    /**
     * Pages and partials whose form tracks its changes with `isDirty` but lets the user leave
     * without asking.
     *
     * @return list<string>
     */
    public function formsLosingUnsavedChanges(): array
    {
        $violations = [];

        foreach ($this->frontendFiles() as $relative) {
            if (! str_starts_with($relative, 'resources/js/pages/') || ! str_ends_with($relative, '.tsx')) {
                continue;
            }

            $source = $this->withoutScriptComments((string) file_get_contents($this->path($relative)));

            if (! str_contains($source, 'isDirty')) {
                continue;
            }

            if (! str_contains($source, '<UnsavedChanges') && ! str_contains($source, '<FormDraft')) {
                $violations[] = "{$relative}: leaving discards the form's changes without asking; render <UnsavedChanges when={isDirty && !processing} /> from @/components/unsaved-changes inside the form, or <FormDraft> from @/components/form-draft for a long one";
            } elseif (preg_match('/<Dialog[\s>]/', $source) && ! str_contains($source, 'useUnsavedChanges(')) {
                $violations[] = "{$relative}: closing the dialog discards the form's changes without asking; pass it onOpenChange from useUnsavedChanges in @/hooks/use-unsaved-changes";
            }
        }

        return $violations;
    }

    /**
     * Routable pages under the bare app layout that never render `<PageContainer>`, so their
     * content runs flush against the sidebar and the screen edge. Which pages get a layout of
     * their own is read from the `layout` switch in `resources/js/app.tsx`: a case that returns
     * anything but `AppLayout` alone lays its pages out itself. Files listed in
     * `shipkit.architecture.pages_without_container` are skipped.
     *
     * @return list<string>
     */
    public function pagesWithoutContainer(): array
    {
        /** @var array<string, string> $exceptions */
        $exceptions = (array) $this->config('architecture.pages_without_container', []);
        $pages = preg_grep('#^resources/js/pages/(?!(?:.*/)?partials/).+\.tsx$#', $this->frontendFiles()) ?: [];

        if ($pages === []) {
            return [];
        }

        $laidOut = $this->pagesWithTheirOwnLayout();

        if ($laidOut === null) {
            return ['resources/js/app.tsx: no page could be checked for <PageContainer>, because the layout switch is not `layout: (name) => { switch (true) { case ...: return ...; default: return AppLayout; } }`; keep that shape or update ProjectLayout::pagesWithoutContainer()'];
        }

        $violations = [];

        foreach ($pages as $relative) {
            $name = substr($relative, strlen('resources/js/pages/'), -strlen('.tsx'));
            $matches = array_filter($laidOut, fn (string $page): bool => str_ends_with($page, '/') ? str_starts_with($name, $page) : $name === $page);

            if ($matches !== [] || array_key_exists($relative, $exceptions)) {
                continue;
            }

            if (! preg_match('/<PageContainer[\s\/>]/', $this->withoutScriptComments((string) file_get_contents($this->path($relative))))) {
                $violations[] = "{$relative}: its content runs flush against the sidebar and screen edge; wrap it in <PageContainer> from @/components/page-container";
            }
        }

        return $violations;
    }

    /**
     * The page names, and the prefixes ending in `/`, that `resources/js/app.tsx` gives a layout
     * other than the bare app layout, or null when its layout switch cannot be read.
     *
     * @return list<string>|null
     */
    private function pagesWithTheirOwnLayout(): ?array
    {
        $path = $this->path('resources/js/app.tsx');
        $source = is_file($path) ? $this->withoutScriptComments((string) file_get_contents($path)) : '';

        if (! preg_match('/\blayout:\s*\(name\)\s*=>\s*\{(.*?)\bdefault:\s*return\s+AppLayout\s*;/s', $source, $switch)) {
            return null;
        }

        preg_match_all('/\bcase\s+(.*?):\s*return\s+([^;]+);/s', $switch[1], $cases, PREG_SET_ORDER);
        $pages = [];

        foreach ($cases as [, $condition, $layout]) {
            if (trim($layout) !== 'AppLayout') {
                preg_match_all('/[\'"]([^\'"]+)[\'"]/', $condition, $literals);
                $pages = [...$pages, ...$literals[1]];
            }
        }

        return $pages;
    }

    /**
     * Classes that step outside the design system, by pattern, with what to do instead.
     */
    private const array OFF_SYSTEM_CLASSES = [
        '/(?<![\w-])(?:bg|text|border(?:-[trblxyse])?|ring(?:-offset)?|stroke|fill|from|via|to|decoration|outline|divide(?:-[xy])?|shadow|accent|caret|placeholder)-(?:(?:slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose)-\d{2,3}|black|white)(?![\w-])/' => 'use a theme colour from resources/css/app.css, such as text-muted-foreground, text-success, or bg-destructive/5',
        '/(?<![\w-])(?:bg|text|border(?:-[trblxyse])?|ring|stroke|fill|from|via|to|decoration|outline|shadow)-\[(?:#|rgb|hsl|oklch)[^\]]*\]/' => 'add the colour to resources/css/app.css as a token, with a light and a dark value',
        '/(?<![\w-])bg-clip-text(?![\w-])/' => 'gradient text is a generated-design cliché and has no checked contrast; use text-foreground',
        '/(?<![\w-])transition-all(?![\w-])/' => 'name what changes, such as transition-colors or transition-transform',
    ];

    /**
     * Styling in the project's screens that bypasses the theme (a named Tailwind colour or a colour
     * written in place, which dark mode and a rebrand both miss), gradient text, and
     * `transition-all`. The primitives in `components/ui` and the files listed in
     * `shipkit.architecture.design_token_exceptions` are skipped.
     *
     * @return list<string>
     */
    public function designSystemViolations(): array
    {
        /** @var array<string, string> $exceptions */
        $exceptions = (array) $this->config('architecture.design_token_exceptions', []);
        $violations = [];

        foreach ($this->frontendFiles() as $relative) {
            if (str_starts_with($relative, 'resources/js/components/ui/') || array_key_exists($relative, $exceptions)) {
                continue;
            }

            $source = $this->withoutScriptComments((string) file_get_contents($this->path($relative)));

            foreach (self::OFF_SYSTEM_CLASSES as $pattern => $instead) {
                preg_match_all($pattern, $source, $matches, PREG_OFFSET_CAPTURE);

                foreach ($matches[0] as [$class, $offset]) {
                    $line = substr_count(substr($source, 0, $offset), "\n") + 1;
                    $violations[] = "{$relative}:{$line}: {$class}: {$instead}";
                }
            }
        }

        return $violations;
    }

    /**
     * Class lists, the primitives included, that mix up `--destructive` and the colour of what sits
     * on it. `text-destructive-foreground` is only readable on `bg-destructive`; an error on the
     * page itself is `text-destructive`.
     *
     * @return list<string>
     */
    public function misplacedDestructiveColours(): array
    {
        $violations = [];

        foreach ($this->frontendFiles() as $relative) {
            $source = $this->withoutScriptComments((string) file_get_contents($this->path($relative)));

            foreach (explode("\n", $source) as $index => $line) {
                $isFilled = preg_match('/(?<![\w:\]-])bg-destructive(?![\w\/-])/', $line) === 1;

                if (! $isFilled && str_contains($line, 'text-destructive-foreground')) {
                    $violations[] = "{$relative}:".($index + 1).': text-destructive-foreground without bg-destructive behind it cannot be read; use text-destructive';
                }

                if ($isFilled && ! str_contains($line, 'text-destructive-foreground')) {
                    $violations[] = "{$relative}:".($index + 1).': bg-destructive needs text-destructive-foreground, which is readable on it in both themes';
                }
            }
        }

        return $violations;
    }

    /**
     * Named text controls in the project's screens that no error message is tied to, so a screen
     * reader does not read the error with the field. `FormField` hands the control its `name` with
     * the rest, so a control inside one never writes its own.
     *
     * @return list<string>
     */
    public function unlinkedFieldViolations(): array
    {
        $violations = [];

        foreach ($this->frontendFiles() as $relative) {
            if (! str_ends_with($relative, '.tsx') || str_starts_with($relative, 'resources/js/components/ui/')) {
                continue;
            }

            $source = $this->withoutScriptComments((string) file_get_contents($this->path($relative)));
            preg_match_all('/<(Input|PasswordInput|Textarea|InputOTP|FileDropzone)\s((?:(?!\/>|<\/).)*?)(?:\/>|<\/)/s', $source, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

            foreach ($matches as $match) {
                $attributes = $match[2][0];

                if (! preg_match('/\bname=/', $attributes) || str_contains($attributes, 'aria-describedby=') || preg_match('/\btype="hidden"/', $attributes)) {
                    continue;
                }

                $line = substr_count(substr($source, 0, $match[0][1]), "\n") + 1;
                $violations[] = "{$relative}:{$line}: <{$match[1][0]}> has no error tied to it; wrap it in FormField from @/components/form-field, or set aria-invalid and aria-describedby";
            }
        }

        return $violations;
    }

    /**
     * TypeScript source with its comments blanked out, keeping line numbers, so a comment that
     * mentions an element is not mistaken for one.
     */
    private function withoutScriptComments(string $source): string
    {
        $blank = fn (array $match): string => preg_replace('/[^\n]/', ' ', $match[0]) ?? '';

        $source = (string) preg_replace_callback('#/\*.*?\*/#s', $blank, $source);

        return (string) preg_replace_callback('#(?<![:"\'\w])//[^\n]*#', $blank, $source);
    }

    /**
     * Every TypeScript source below `resources/js`, relative to the project, except generated code.
     *
     * @return list<string>
     */
    public function frontendFiles(): array
    {
        $path = $this->path('resources/js');

        if (! is_dir($path)) {
            return [];
        }

        $files = [];

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            $relative = substr($file->getPathname(), strlen($this->path()) + 1);

            $isGenerated = array_filter(self::GENERATED_FRONTEND_PATHS, fn (string $generated): bool => str_starts_with($relative, $generated)) !== [];

            if (in_array($file->getExtension(), ['ts', 'tsx'], true) && ! $isGenerated) {
                $files[] = $relative;
            }
        }

        sort($files);

        return $files;
    }

    /**
     * The class a PHP file below `app/` declares, following the PSR-4 mapping.
     */
    public function classForAppFile(string $path): string
    {
        $relative = substr($path, strlen($this->appPath()) + 1, -strlen('.php'));

        return $this->appNamespaceFor($relative);
    }

    /**
     * A setting from the project's `config/shipkit.php`, readable before the application boots.
     */
    public function config(string $key, mixed $default = null): mixed
    {
        $this->config ??= $this->loadConfig();

        return Arr::get($this->config, $key, $default);
    }

    /**
     * @return array<string, mixed>
     */
    private function loadConfig(): array
    {
        $path = $this->path('config/shipkit.php');
        $config = is_file($path) ? require $path : [];

        return is_array($config) ? $config : [];
    }

    private function resolveAppNamespace(): string
    {
        $path = $this->path('composer.json');
        $composer = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        foreach ($composer['autoload']['psr-4'] ?? [] as $namespace => $paths) {
            foreach ((array) $paths as $path) {
                if (trim((string) $path, '/') === 'app') {
                    return (string) $namespace;
                }
            }
        }

        throw new RuntimeException("{$path} does not map a PSR-4 namespace to app/.");
    }
}
