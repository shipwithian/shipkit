<?php

namespace App\Mcp\Methods;

use App\Mcp\Support\ConsequentialActionConfirmation;
use App\Support\Mcp\AllowsUnverifiedEmail;
use Generator;
use Illuminate\Container\Container;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Methods\CallTool;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Transport\JsonRpcRequest;
use Laravel\Mcp\Transport\JsonRpcResponse;
use ReflectionClass;

/**
 * How the app's server calls a tool, for every tool alike.
 *
 * It calls one only once the user has verified their email address, as the `verified` middleware
 * does for the web pages, so someone who signed up with an address they do not own cannot act
 * through an AI client either. A tool marked `#[AllowsUnverifiedEmail]` works before that.
 *
 * A confirmed call sent again gets its first result without running the tool, which would
 * otherwise check its arguments against what the call has since changed and answer, say, that the
 * record it deleted does not exist.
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

        $tool = $this->tool($request, $context);

        if ($tool !== null) {
            $replay = Container::getInstance()->make(ConsequentialActionConfirmation::class)->replay($tool::class);

            if ($replay !== null) {
                return (new ReplayedResponse)->from($tool, $request, $replay);
            }
        }

        return parent::handle($request, $context);
    }

    private function tool(JsonRpcRequest $request, ServerContext $context): ?Tool
    {
        return $context->tools()->first(fn (Tool $tool): bool => $tool->name() === $request->get('name'));
    }

    private function allowsUnverifiedEmail(JsonRpcRequest $request, ServerContext $context): bool
    {
        $tool = $this->tool($request, $context);

        // An unknown name gets the parent's own error, which tells the client more.
        return $tool === null || (new ReflectionClass($tool))->getAttributes(AllowsUnverifiedEmail::class) !== [];
    }
}
