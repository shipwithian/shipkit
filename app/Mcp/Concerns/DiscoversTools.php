<?php

namespace App\Mcp\Concerns;

use App\Support\Mcp\ForGuests;
use Laravel\Mcp\Server\Tool;
use ReflectionClass;

/**
 * Offers every tool in `app/Mcp/Tools/{Feature}`, in path order, so creating a tool's file
 * registers it. A tool a `#[ForGuests]` server lists belongs to signed-out visitors and is left out.
 */
trait DiscoversTools
{
    /**
     * @return list<class-string<Tool>>
     */
    protected function discoveredTools(): array
    {
        $guestTools = $this->guestTools();
        $tools = [];

        foreach (glob(app_path('Mcp/Tools/*/*Tool.php')) ?: [] as $path) {
            $class = app()->getNamespace().'Mcp\\Tools\\'.basename(dirname($path)).'\\'.basename($path, '.php');

            if (is_subclass_of($class, Tool::class)
                && ! (new ReflectionClass($class))->isAbstract()
                && ! in_array($class, $guestTools, true)) {
                $tools[] = $class;
            }
        }

        return $tools;
    }

    /**
     * @return list<string>
     */
    private function guestTools(): array
    {
        $tools = [];

        foreach (glob(app_path('Mcp/Servers/*.php')) ?: [] as $path) {
            /** @var class-string $class */
            $class = app()->getNamespace().'Mcp\\Servers\\'.basename($path, '.php');
            $server = new ReflectionClass($class);

            if ($server->getAttributes(ForGuests::class) !== []) {
                $tools = [...$tools, ...array_values((array) ($server->getDefaultProperties()['tools'] ?? []))];
            }
        }

        return $tools;
    }
}
