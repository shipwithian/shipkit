<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Support\Str;
use Laravel\Mcp\Console\Commands\MakeToolCommand;

/**
 * laravel/mcp's `make:mcp-tool`, which also fills in the snake_case name and the title that
 * stubs/mcp-tool.stub leaves open and the tool conventions require.
 */
#[Description('Create a new MCP tool class')]
class MakeMcpToolCommand extends MakeToolCommand
{
    protected $name = 'make:mcp-tool';

    protected function buildClass($name): string
    {
        $tool = Str::chopEnd(class_basename($name), 'Tool');

        return strtr(parent::buildClass($name), [
            '{{ toolName }}' => Str::snake($tool),
            '{{ toolTitle }}' => Str::ucfirst(Str::lower(Str::headline($tool))),
        ]);
    }
}
