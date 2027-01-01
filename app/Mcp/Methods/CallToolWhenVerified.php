<?php

namespace App\Mcp\Methods;

use App\Support\Mcp\AllowsUnverifiedEmail;
use Generator;
use Illuminate\Container\Container;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Methods\CallTool;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Transport\JsonRpcRequest;
use Laravel\Mcp\Transport\JsonRpcResponse;
use ReflectionClass;

/**
 * Calls a tool only once the user has verified their email address, as the `verified` middleware
 * does for the web pages, so someone who signed up with an address they do not own cannot act
 * through an AI client either. A tool marked `#[AllowsUnverifiedEmail]` works before that.
 */
class CallToolWhenVerified extends CallTool
{
    /**
     * @return JsonRpcResponse|Generator<JsonRpcResponse>
     */
    public function handle(JsonRpcRequest $request, ServerContext $context): Generator|JsonRpcResponse
    {
        $user = Container::getInstance()->make(Request::class)->user();

        if ($user instanceof MustVerifyEmail && ! $user->hasVerifiedEmail() && ! $this->allowsUnverifiedEmail($request, $context)) {
            return JsonRpcResponse::result($request->id, [
                'content' => [[
                    'type' => 'text',
                    'text' => 'The signed-in user has not verified their email address, so this tool is not available yet. Ask them to open the link in the verification email, or to request a new one in the app, and then try again.',
                ]],
                'isError' => true,
            ]);
        }

        return parent::handle($request, $context);
    }

    private function allowsUnverifiedEmail(JsonRpcRequest $request, ServerContext $context): bool
    {
        $tool = $context->tools()->first(fn ($tool): bool => $tool->name() === $request->get('name'));

        // An unknown name gets the parent's own error, which tells the client more.
        return $tool === null || (new ReflectionClass($tool))->getAttributes(AllowsUnverifiedEmail::class) !== [];
    }
}
