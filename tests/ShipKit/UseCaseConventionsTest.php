<?php

use App\Support\Architecture\ProjectLayout;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

/**
 * A scratch project with the given files and `shipkit.architecture` settings, read through its
 * own layout.
 *
 * @param  array<string, string>  $files
 * @param  array<string, mixed>  $architecture
 */
function conventionsLayout(array $files, array $architecture = []): ProjectLayout
{
    $basePath = sys_get_temp_dir().'/shipkit-conventions-'.Str::uuid();
    $filesystem = new Filesystem;
    $files['composer.json'] = (string) json_encode(['autoload' => ['psr-4' => ['App\\' => 'app/']]]);
    $files['config/shipkit.php'] = '<?php return '.var_export(['architecture' => $architecture], true).';';

    foreach ($files as $path => $contents) {
        $filesystem->ensureDirectoryExists(dirname("{$basePath}/{$path}"));
        $filesystem->put("{$basePath}/{$path}", $contents);
    }

    return new ProjectLayout($basePath);
}

/**
 * A PHP class file with one method body.
 */
function classWithBody(string $namespace, string $class, string $body, string $signature = 'public function handle(): void'): string
{
    return "<?php\n\nnamespace {$namespace};\n\nclass {$class}\n{\n    {$signature}\n    {\n        {$body}\n    }\n}\n";
}

afterEach(function () {
    foreach (glob(sys_get_temp_dir().'/shipkit-conventions-*', GLOB_ONLYDIR) ?: [] as $path) {
        (new Filesystem)->deleteDirectory($path);
    }
});

it('refuses a controller or tool that writes or causes a side effect itself', function (string $path, string $body, int $violations) {
    $namespace = str_starts_with($path, 'app/Mcp') ? 'App\\Mcp\\Tools\\Orders' : 'App\\Http\\Controllers\\Orders';

    expect(conventionsLayout([$path => classWithBody($namespace, pathinfo($path, PATHINFO_FILENAME), $body)])->deliverySideEffectViolations())
        ->toHaveCount($violations);
})->with([
    'a model update' => ['app/Http/Controllers/Orders/OrderController.php', '$order->update($data);', 1],
    'a relation create' => ['app/Http/Controllers/Orders/OrderController.php', '$request->user()->orders()->create($data);', 1],
    'a notification' => ['app/Http/Controllers/Orders/OrderController.php', '$user->notify(new OrderShipped);', 1],
    'mail' => ['app/Http/Controllers/Orders/OrderController.php', 'Mail::to($user)->send(new OrderShipped);', 1],
    'a password reset link' => ['app/Http/Controllers/Orders/OrderController.php', 'Password::broker()->sendResetLink($credentials);', 1],
    'an event' => ['app/Http/Controllers/Orders/OrderController.php', 'event(new OrderShipped);', 1],
    'a job' => ['app/Http/Controllers/Orders/OrderController.php', 'ShipOrder::dispatch($order);', 1],
    'a dispatch helper' => ['app/Http/Controllers/Orders/OrderController.php', 'dispatch(new ShipOrder($order));', 1],
    'a synchronous dispatch helper' => ['app/Http/Controllers/Orders/OrderController.php', 'dispatch_sync(new ShipOrder($order));', 1],
    'a synchronous job' => ['app/Http/Controllers/Orders/OrderController.php', 'ShipOrder::dispatchSync($order);', 1],
    'a job after the response' => ['app/Http/Controllers/Orders/OrderController.php', 'ShipOrder::dispatchAfterResponse($order);', 1],
    'a tool deleting' => ['app/Mcp/Tools/Orders/CancelOrderTool.php', '$order->delete();', 1],
    'an Action' => ['app/Http/Controllers/Orders/OrderController.php', '$updateOrder->handle($request->user(), $order, $data);', 0],
    'a comment that mentions a write' => ['app/Http/Controllers/Orders/OrderController.php', '/* never $order->update() here */ $updateOrder->handle($order);', 0],
]);

it('skips a controller listed with its reason', function () {
    $layout = conventionsLayout(
        ['app/Http/Controllers/HealthCheckController.php' => classWithBody('App\\Http\\Controllers', 'HealthCheckController', 'Event::dispatch(new DiagnosingHealth);')],
        ['delivery_side_effects' => ['app/Http/Controllers/HealthCheckController.php' => 'dispatches the diagnosis event']],
    );

    expect($layout->deliverySideEffectViolations())->toBeEmpty();
});

it('refuses a Query that writes', function (string $body, int $violations) {
    expect(conventionsLayout(['app/Queries/Orders/OrderListQuery.php' => classWithBody('App\\Queries\\Orders', 'OrderListQuery', $body)])->queryWriteViolations())
        ->toHaveCount($violations);
})->with([
    'an update' => ['Order::query()->where(\'seen\', false)->update([\'seen\' => true]);', 1],
    'a job' => ['RefreshTotals::dispatch();', 1],
    'the cache' => ['Cache::put(\'orders\', $orders);', 1],
    'a read' => ['return Order::query()->with(\'items\')->latest()->paginate(25);', 0],
]);

it('keeps an Action or Query to one public handle method that names the acting user actor', function (string $class, int $violations) {
    expect(conventionsLayout(['app/Actions/Orders/PlaceOrderAction.php' => $class])->useCaseShapeViolations())
        ->toHaveCount($violations);
})->with([
    'the acting user as $actor' => [classWithBody('App\\Actions\\Orders', 'PlaceOrderAction', 'return;', 'public function handle(User $actor, Order $order): void'), 0],
    'a constructor and a private helper' => ["<?php\n\nnamespace App\\Actions\\Orders;\n\nclass PlaceOrderAction\n{\n    public function __construct(private Cart \$cart) {}\n\n    public function handle(User \$actor): void {}\n\n    private function total(): int { return 0; }\n}\n", 0],
    'no user at all' => [classWithBody('App\\Actions\\Orders', 'PlaceOrderAction', 'return;', 'public function handle(string $orderId): void'), 0],
    'the acting user as $user' => [classWithBody('App\\Actions\\Orders', 'PlaceOrderAction', 'return;', 'public function handle(User $user, Order $order): void'), 1],
    'a second public method' => ["<?php\n\nnamespace App\\Actions\\Orders;\n\nclass PlaceOrderAction\n{\n    public function handle(User \$actor): void {}\n\n    public static function cacheKey(string \$id): string { return \$id; }\n}\n", 1],
    'the acting user as $user, without a return type' => [classWithBody('App\\Actions\\Orders', 'PlaceOrderAction', 'return;', 'public function handle(User $user, Order $order = new Order())'), 1],
    'a subject user after the actor' => [classWithBody('App\\Actions\\Orders', 'PlaceOrderAction', 'return;', 'public function handle(User $actor, User $user): void'), 0],
]);

it('refuses ambient request state in services, jobs, listeners, notifications, commands, and MCP support', function (string $folder) {
    $class = Str::studly(basename($folder)).'Probe';
    $namespace = 'App\\'.str_replace('/', '\\', Str::after($folder, 'app/'));

    expect(conventionsLayout(["{$folder}/{$class}.php" => classWithBody($namespace, $class, 'return auth()->user();')])->ambientStateViolations())
        ->toHaveCount(1);
})->with(['app/Services', 'app/Jobs', 'app/Listeners', 'app/Notifications', 'app/Console/Commands', 'app/Mcp/Support']);

it('refuses an index page whose list loads every row', function (string $returns, int $violations, array $architecture) {
    $controller = "<?php\n\nnamespace App\\Http\\Controllers\\Orders;\n\nuse App\\Queries\\Orders\\OrderListQuery;\nuse App\\Queries\\Orders\\OrderStatusListQuery;\n\nclass OrderController\n{\n    public function index(ListRequest \$request, OrderListQuery \$orderList, OrderStatusListQuery \$statusList): Response\n    {\n        return Inertia::render('orders/index', []);\n    }\n\n    public function store(): void {}\n}\n";

    expect(conventionsLayout([
        'app/Http/Controllers/Orders/OrderController.php' => $controller,
        'app/Queries/Orders/OrderListQuery.php' => classWithBody('App\\Queries\\Orders', 'OrderListQuery', 'return Order::query()->get();', "public function handle(?string \$search = null): {$returns}"),
        'app/Queries/Orders/OrderStatusListQuery.php' => classWithBody('App\\Queries\\Orders', 'OrderStatusListQuery', 'return Status::query()->get();', 'public function handle(): Collection'),
    ], $architecture)->unpaginatedIndexViolations())->toHaveCount($violations);
})->with([
    'a paginated list beside a collection of filter options' => ['LengthAwarePaginator', 0, []],
    'every row' => ['Collection', 1, []],
    'every row, listed with its reason' => ['Collection', 0, ['unpaginated_index_pages' => ['app/Http/Controllers/Orders/OrderController.php' => 'a fixed enum bounds the list']]],
]);

it('refuses a model without a factory', function (array $files, int $violations, array $architecture) {
    expect(conventionsLayout($files, $architecture)->modelsWithoutFactories())->toHaveCount($violations);
})->with([
    'a model with HasFactory and its factory' => [[
        'app/Models/Order.php' => "<?php\n\nnamespace App\\Models;\n\nclass Order extends Model\n{\n    use HasFactory;\n}\n",
        'database/factories/OrderFactory.php' => "<?php\n",
    ], 0, []],
    'a model with neither' => [['app/Models/Order.php' => "<?php\n\nnamespace App\\Models;\n\nclass Order extends Model {}\n"], 2, []],
    'a pivot' => [['app/Models/OrderItem.php' => "<?php\n\nnamespace App\\Models;\n\nclass OrderItem extends Pivot {}\n"], 0, []],
    'a model listed with its reason' => [['app/Models/Order.php' => "<?php\n\nnamespace App\\Models;\n\nclass Order extends Model {}\n"], 0, ['models_without_factories' => ['app/Models/Order.php' => 'a package creates it']]],
]);

it('refuses an exception that names several broken rules', function (string $body, int $violations) {
    expect(conventionsLayout(['app/Exceptions/OrderCannotBeChanged.php' => "<?php\n\nnamespace App\\Exceptions;\n\nclass OrderCannotBeChanged extends DomainException\n{\n{$body}\n}\n"])->exceptionShapeViolations())
        ->toHaveCount($violations);
})->with([
    'one rule' => ["    public function __construct()\n    {\n        parent::__construct('A shipped order cannot be changed.');\n    }", 0],
    'named constructors' => ["    public static function shipped(): self { return new self('shipped'); }\n    public static function refunded(): self { return new self('refunded'); }", 2],
]);

it('refuses a prop that formats a date on the server', function (string $value, int $violations) {
    expect(conventionsLayout(['app/Http/Props/Orders/OrderListItem.php' => "<?php\n\nnamespace App\\Http\\Props\\Orders;\n\nfinal readonly class OrderListItem\n{\n    public static function from(\$order): array\n    {\n        return ['placed_at' => {$value}];\n    }\n}\n"])->propDateViolations())
        ->toHaveCount($violations);
})->with([
    'an ISO string' => ['$order->placed_at?->toIso8601String()', 0],
    'a relative date' => ['$order->placed_at?->diffForHumans()', 1],
]);
