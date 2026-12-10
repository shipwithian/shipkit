<?php

namespace Tests\Fixtures\Mcp;

use App\Mcp\Concerns\ReportsDomainExceptions;
use App\Mcp\Support\ConsequentialActionConfirmation;
use Closure;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

/**
 * A consequential tool built the documented way: it confirms before acting and reports broken rules.
 */
#[Name('place_test_order')]
#[IsDestructive]
class PlaceTestOrderTool extends Tool
{
    use ReportsDomainExceptions;

    /** @var list<array<string, mixed>> */
    public static array $placed = [];

    /** Runs inside the action, to act while the first confirmed call is still running. */
    public static ?Closure $duringAct = null;

    public function handle(Request $request, ConsequentialActionConfirmation $confirmation): Response|ResponseFactory
    {
        $validated = $request->validate(['item' => 'required|string', 'quantity' => 'required|integer|min:1']);

        return $this->reportingDomainExceptions(fn (): Response|ResponseFactory => $confirmation->confirmBeforeActing(
            $request,
            static::class,
            $validated,
            fn (): string => "Order {$validated['quantity']} × {$validated['item']}.",
            function () use ($validated): array {
                if ($validated['item'] === 'sold-out coffee') {
                    throw new CoffeeIsSoldOut('This coffee is sold out today.');
                }

                if (self::$duringAct !== null) {
                    (self::$duringAct)();
                }

                self::$placed[] = $validated;

                return ['order_number' => count(self::$placed)];
            },
        ));
    }

    /**
     * @return array<string, mixed>
     */
    public function outputSchema(JsonSchema $schema): array
    {
        return ['confirmed' => $schema->boolean()->required()];
    }
}
