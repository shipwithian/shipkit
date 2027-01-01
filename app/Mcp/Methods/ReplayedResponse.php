<?php

namespace App\Mcp\Methods;

use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\ToolInvoker;
use Laravel\Mcp\Transport\JsonRpcRequest;
use Laravel\Mcp\Transport\JsonRpcResponse;

/**
 * Answers a tool call with a response the tool already gave, without running the tool, in the
 * same shape running it would.
 */
final class ReplayedResponse extends ToolInvoker
{
    public function from(Tool $tool, JsonRpcRequest $request, Response|ResponseFactory $response): JsonRpcResponse
    {
        return $this->toJsonRpcResponse($request, $response, $this->serializable($tool));
    }
}
