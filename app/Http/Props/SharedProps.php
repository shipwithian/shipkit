<?php

namespace App\Http\Props;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The props every Inertia page receives, shared by `HandleInertiaRequests`.
 */
#[TypeScript]
final readonly class SharedProps extends PageProps
{
    /**
     * @param  array<string, bool>  $flags  whether each flag in app/Flags is on for the visitor, keyed by the flag's name
     */
    public function __construct(
        public string $name,
        public AuthProps $auth,
        public bool $sidebarOpen,
        public array $flags,
    ) {}
}
