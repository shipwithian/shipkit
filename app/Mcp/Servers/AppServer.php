<?php

namespace App\Mcp\Servers;

use App\Mcp\Concerns\DiscoversTools;
use App\Mcp\Methods\CallToolWhenVerified;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * The app's MCP server, at `/mcp`. Every tool acts as the signed-in user, and every tool in
 * `app/Mcp/Tools` is offered here unless a guest server lists it.
 */
#[Version('1.0.0')]
class AppServer extends Server
{
    use DiscoversTools;

    public int $defaultPaginationLength = 50;

    protected string $instructions = <<<'MARKDOWN'
        Tools act as the signed-in user and can do only what that user can do in the app. Read-only tools
        never change anything. A tool marked destructive first returns a summary and a confirmation_token;
        show the summary to the user, and call the tool again with the token only after they agree. Sending that confirmed call again is
        safe: it returns the first result and does nothing more.
        MARKDOWN;

    protected function boot(): void
    {
        $this->addMethod('tools/call', CallToolWhenVerified::class);
        $this->tools = $this->discoveredTools();
        $this->name = (string) config('app.name');
        $this->instructions = "{$this->name}: ".$this->instructions;
    }
}
