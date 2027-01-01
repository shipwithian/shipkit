<?php

namespace App\Mcp\Servers;

use App\Mcp\Methods\CallToolWhenVerified;
use App\Mcp\Tools\AccessControl\CreateInviteLinkTool;
use App\Mcp\Tools\AccessControl\CreateRoleTool;
use App\Mcp\Tools\AccessControl\DeleteRoleTool;
use App\Mcp\Tools\AccessControl\ListInviteLinksTool;
use App\Mcp\Tools\AccessControl\ListPermissionsTool;
use App\Mcp\Tools\AccessControl\ListRolesTool;
use App\Mcp\Tools\AccessControl\ListUsersTool;
use App\Mcp\Tools\AccessControl\RevokeInviteLinkTool;
use App\Mcp\Tools\AccessControl\SyncRolePermissionsTool;
use App\Mcp\Tools\AccessControl\SyncUserRolesTool;
use App\Mcp\Tools\Settings\ShowMyProfileTool;
use App\Mcp\Tools\Settings\UpdateMyProfileTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * The app's MCP server, at `/mcp`. Every tool acts as the signed-in user.
 */
#[Version('1.0.0')]
class AppServer extends Server
{
    public int $defaultPaginationLength = 50;

    protected string $instructions = <<<'MARKDOWN'
        Tools act as the signed-in user and can do only what that user can do in the app. Read-only tools
        never change anything. A tool marked destructive first returns a summary and a confirmation_token;
        show the summary to the user, and call the tool again with the token only after they agree.
        MARKDOWN;

    /**
     * @var array<int, class-string<Server\Tool>>
     */
    protected array $tools = [
        ShowMyProfileTool::class,
        UpdateMyProfileTool::class,
        ListRolesTool::class,
        ListUsersTool::class,
        ListPermissionsTool::class,
        CreateRoleTool::class,
        DeleteRoleTool::class,
        SyncUserRolesTool::class,
        SyncRolePermissionsTool::class,
        ListInviteLinksTool::class,
        CreateInviteLinkTool::class,
        RevokeInviteLinkTool::class,
    ];

    protected function boot(): void
    {
        $this->addMethod('tools/call', CallToolWhenVerified::class);
        $this->name = (string) config('app.name');
        $this->instructions = "{$this->name}: ".$this->instructions;
    }
}
