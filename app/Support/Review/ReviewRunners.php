<?php

namespace App\Support\Review;

use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Resolves the review runner configured in `shipkit.review.runner`.
 */
class ReviewRunners
{
    /**
     * Every supported runner, by the name `shipkit.review.runner` gives it.
     *
     * @var array<string, class-string<ReviewRunner>>
     */
    public const array RUNNERS = [
        'claude' => ClaudeReviewRunner::class,
        'codex' => CodexReviewRunner::class,
    ];

    /**
     * Known runners that are not supported yet, with the reason shown when configured.
     *
     * @var array<string, string>
     */
    public const array UNSUPPORTED = [
        'antigravity' => 'Antigravity headless print mode requires interactive sign-in, has a known subprocess hang, and has no JSON schema flag',
    ];

    /**
     * @throws RuntimeException when the configured primary runner is unsupported
     */
    public function configured(): ReviewRunner
    {
        return $this->resolve(strtolower(trim((string) config('shipkit.review.runner', 'claude'))), 'shipkit.review.runner');
    }

    /**
     * Ordered list of configured independent runners: primary first, followed by any unique
     * fallbacks from `shipkit.review.fallback`.
     *
     * @return non-empty-list<ReviewRunner>
     *
     * @throws RuntimeException when the primary or any fallback runner is unsupported
     */
    public function chain(): array
    {
        $primary = $this->configured();
        $chain = [$primary];
        $seen = [$primary->name() => true];

        foreach ($this->fallbackNames() as $name) {
            $runner = $this->resolve($name, 'shipkit.review.fallback');

            if (! isset($seen[$runner->name()])) {
                $chain[] = $runner;
                $seen[$runner->name()] = true;
            }
        }

        return $chain;
    }

    /**
     * Return the configured runners whose binaries are installed on PATH, in priority order.
     *
     * @param  non-empty-list<ReviewRunner>  $chain
     * @return list<ReviewRunner>
     */
    public function installed(array $chain, ExecutableFinder $executables): array
    {
        return array_values(array_filter(
            $chain,
            fn (ReviewRunner $runner): bool => $executables->find($runner->binary()) !== null,
        ));
    }

    /**
     * Return the configured runners whose CI API key secret exists on GitHub, in priority order.
     *
     * @param  non-empty-list<ReviewRunner>  $chain
     * @param  list<string>  $secretNames
     * @return list<ReviewRunner>
     */
    private function withSecrets(array $chain, array $secretNames): array
    {
        return array_values(array_filter(
            $chain,
            fn (ReviewRunner $runner): bool => in_array($runner->apiKeySecret(), $secretNames, true),
        ));
    }

    /**
     * Evaluate CI API key secret availability for a runner chain, returning an error when no
     * runner has its secret set or a warning when only a fallback runner's secret is set.
     *
     * @param  non-empty-list<ReviewRunner>  $chain
     * @param  list<string>  $secretNames
     * @return array{missing: ?string, warning: ?string}
     */
    public function ciSecretStatus(array $chain, array $secretNames, string $repository): array
    {
        $available = $this->withSecrets($chain, $secretNames);
        $primary = $chain[0];

        if ($available === []) {
            $needed = implode(' or ', array_map(fn (ReviewRunner $runner): string => $runner->apiKeySecret(), $chain));

            return [
                'missing' => "{$repository} has no {$needed} secret for CI reviews (add one with `gh secret set {$primary->apiKeySecret()}`).",
                'warning' => null,
            ];
        }

        if ($available[0]->name() !== $primary->name()) {
            return [
                'missing' => null,
                'warning' => "{$repository} has no {$primary->apiKeySecret()} secret; CI reviews will fall back to {$available[0]->label()}.",
            ];
        }

        return ['missing' => null, 'warning' => null];
    }

    /**
     * Human-readable install guidance when none of the configured runners are installed.
     *
     * @param  non-empty-list<ReviewRunner>  $chain
     */
    public function missingGuidance(array $chain): string
    {
        if (count($chain) === 1) {
            $only = $chain[0];

            return "{$only->binary()} is not installed. Install {$only->label()} from {$only->installSite()}.";
        }

        $binaries = implode(', ', array_map(fn (ReviewRunner $runner): string => $runner->binary(), $chain));
        $installs = implode(' or ', array_map(
            fn (ReviewRunner $runner): string => "{$runner->label()} ({$runner->installSite()})",
            $chain,
        ));

        return "None of the configured review runners ({$binaries}) are installed. Install {$installs}.";
    }

    /**
     * @return list<string>
     */
    private function fallbackNames(): array
    {
        $raw = config('shipkit.review.fallback');

        if ($raw === null || $raw === false) {
            return [];
        }

        $entries = is_array($raw)
            ? array_map(fn (mixed $item): string => strtolower(trim((string) $item)), $raw)
            : array_map(fn (string $item): string => strtolower(trim($item)), explode(',', (string) $raw));

        return array_values(array_filter(
            $entries,
            fn (string $name): bool => $name !== '' && $name !== 'none' && $name !== 'false',
        ));
    }

    /**
     * @throws RuntimeException when the named runner is unsupported
     */
    private function resolve(string $runner, string $setting): ReviewRunner
    {
        if (isset(self::RUNNERS[$runner])) {
            return app()->make(self::RUNNERS[$runner]);
        }

        $supported = implode(', ', array_keys(self::RUNNERS));

        if (isset(self::UNSUPPORTED[$runner])) {
            throw new RuntimeException("{$setting} is set to `{$runner}`, which is not supported yet (".self::UNSUPPORTED[$runner]."). Use one of: {$supported}.");
        }

        throw new RuntimeException("Unsupported {$setting} `{$runner}`. Supported runners are: {$supported}.");
    }
}
