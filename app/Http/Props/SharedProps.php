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
     * @param  list<string>  $viewable  the models whose list the visitor may open, such as `User`; see `ViewableModels`
     * @param  array<string, bool>  $flags  whether each flag in app/Flags is on for the visitor, keyed by the flag's name
     */
    public function __construct(
        public string $name,
        public AuthProps $auth,
        public array $viewable,
        public bool $sidebarOpen,
        public array $flags,
    ) {}
}
