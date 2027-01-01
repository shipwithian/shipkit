<?php

namespace App\Mcp\Support;

use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

/**
 * The confirmation step every consequential tool (one marked `#[IsDestructive]`) uses: type-hint it
 * in the tool's `handle()` and run the action through `confirmBeforeActing()`.
 *
 * The first call returns a summary and a `confirmation_token` and changes nothing. The call with
 * the token acts. The token is encrypted, lasts ten minutes, is bound to this tool, the exact
 * arguments, and the user, and is single-use: repeating the confirmed call returns the first
 * result without acting again, so the token is also the idempotency key. `replay()` answers such a
 * repeat before the tool runs.
 *
 * This confirms what the model saw. The human gate is the AI client's own approval prompt for
 * destructive tools.
 *
 * Single use depends on a cache every worker shares and that does not evict early (database or
 * Redis, not `array` or `file` across servers): the lock and the first result live there.
 */
final class ConsequentialActionConfirmation
{
    /** How long a confirmation_token works, and how long the first result is kept for replays. */
    public const int TOKEN_MINUTES = 10;

    /** How long one confirmed call may hold the lock, so a crashed worker blocks its token for at most this. */
    public const int LOCK_SECONDS = 120;

    /**
     * @param  Request  $call  the call as the client sent it: a tool's own request may have had arguments merged into it
     */
    public function __construct(private readonly Request $call) {}

    /**
     * The first result of a confirmed call sent again exactly as before, or null when this call has
     * not acted. The server asks before the tool runs, so a repeat gets its answer although acting
     * changed what the tool would check now, such as the record it deleted. It never acts.
     *
     * @param  class-string  $tool
     */
    public function replay(string $tool): Response|ResponseFactory|null
    {
        $token = $this->call->get('confirmation_token');
        $nonce = is_string($token) ? ($this->claims($this->call, $tool, $token)['nonce'] ?? null) : null;

        if ($nonce === null) {
            return null;
        }

        return $this->whileLocked($nonce, function () use ($nonce): ?ResponseFactory {
            if (Cache::get("mcp-confirmation:{$nonce}:call") !== $this->fingerprint($this->call->all())) {
                return null;
            }

            /** @var array<string, mixed>|null $result */
            $result = Cache::get("mcp-confirmation:{$nonce}:result");

            return $result === null ? null : Response::structured($result);
        });
    }

    /**
     * @param  class-string  $tool  the tool asking, so a token for one tool never confirms another
     * @param  array<string, mixed>  $arguments  the validated arguments the action will use
     * @param  Closure(): string  $summary  what will happen, in words the user can approve
     * @param  Closure(): array<string, mixed>  $act  perform the action and return its structured result
     */
    public function confirmBeforeActing(Request $request, string $tool, array $arguments, Closure $summary, Closure $act): Response|ResponseFactory
    {
        $token = $request->get('confirmation_token');

        if (! is_string($token) || $token === '') {
            return Response::structured([
                'confirmed' => false,
                'summary' => $summary(),
                'confirmation_token' => $this->issueConfirmationToken($request, $tool, $arguments),
                'expires_in_minutes' => self::TOKEN_MINUTES,
            ]);
        }

        $nonce = $this->redeemConfirmationToken($request, $tool, $arguments, $token);

        return $this->whileLocked($nonce, function () use ($nonce, $act): ResponseFactory {
            $resultKey = "mcp-confirmation:{$nonce}:result";

            /** @var array<string, mixed>|null $result */
            $result = Cache::get($resultKey);

            if ($result === null) {
                $result = ['confirmed' => true, ...$act()];
                $expiresAt = now()->addMinutes(self::TOKEN_MINUTES);
                Cache::put($resultKey, $result, $expiresAt);
                Cache::put("mcp-confirmation:{$nonce}:call", $this->fingerprint($this->call->all()), $expiresAt);
            }

            return Response::structured($result);
        });
    }

    /**
     * Run the work while holding this confirmation's lock, so a repeat never overtakes the call
     * that is still acting.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $work
     * @return TResult|Response
     */
    private function whileLocked(string $nonce, Closure $work): mixed
    {
        try {
            return Cache::lock("mcp-confirmation:{$nonce}:lock", self::LOCK_SECONDS)
                ->block((int) config('mcp.confirmation_lock_wait_seconds'), $work);
        } catch (LockTimeoutException) {
            return Response::error('This action is still being processed. Call again in a moment with the same confirmation_token.');
        }
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function issueConfirmationToken(Request $request, string $tool, array $arguments): string
    {
        return Crypt::encryptString((string) json_encode([
            'nonce' => (string) Str::uuid(),
            'tool' => $tool,
            'user' => $request->user()?->getAuthIdentifier(),
            'arguments' => $this->fingerprint($arguments),
            'expires_at' => now()->addMinutes(self::TOKEN_MINUTES)->getTimestamp(),
        ]));
    }

    /**
     * Check the token belongs to this tool, these arguments, and this user, and has not expired.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function redeemConfirmationToken(Request $request, string $tool, array $arguments, string $token): string
    {
        $claims = $this->claims($request, $tool, $token);

        if ($claims === null || $claims['arguments'] !== $this->fingerprint($arguments)) {
            throw ValidationException::withMessages([
                'confirmation_token' => 'This confirmation_token is invalid, expired, or was issued for different details. Call the tool again without a token to get a new summary, show it to the user, and confirm with the new token.',
            ]);
        }

        return $claims['nonce'];
    }

    /**
     * What the token says, or null when it is forged, expired, or issued to another tool or user.
     *
     * @return array{nonce: string, arguments: string|null}|null
     */
    private function claims(Request $request, string $tool, string $token): ?array
    {
        try {
            /** @var array{nonce?: string, tool?: string, user?: int|string|null, arguments?: string, expires_at?: int} $claims */
            $claims = (array) json_decode(Crypt::decryptString($token), true);
        } catch (DecryptException) {
            return null;
        }

        $valid = ($claims['tool'] ?? null) === $tool
            && ($claims['user'] ?? null) === $request->user()?->getAuthIdentifier()
            && ($claims['expires_at'] ?? 0) >= now()->getTimestamp()
            && is_string($claims['nonce'] ?? null);

        return $valid ? ['nonce' => (string) $claims['nonce'], 'arguments' => $claims['arguments'] ?? null] : null;
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function fingerprint(array $arguments): string
    {
        unset($arguments['confirmation_token']);
        ksort($arguments);

        return hash('sha256', (string) json_encode($arguments));
    }
}
