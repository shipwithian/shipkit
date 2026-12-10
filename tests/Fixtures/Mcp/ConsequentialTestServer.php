<?php

namespace Tests\Fixtures\Mcp;

use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Tool;

class ConsequentialTestServer extends Server
{
    /** @var array<int, class-string<Tool>> */
    protected array $tools = [PlaceTestOrderTool::class, CancelTestOrderTool::class];
}
