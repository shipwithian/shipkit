<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Excluded guidelines
    |--------------------------------------------------------------------------
    |
    | Boost writes its guidelines into CLAUDE.md and AGENTS.md, which every agent session loads in
    | full. These are left out because the checks, a skill, or ShipKit's own guidelines already say
    | what this project needs of them. Boost's main guideline is replaced by the shorter one in
    | .ai/guidelines/boost.
    |
    */

    'guidelines' => [
        'exclude' => [
            'deployments',
            'foundation',
            'inertia-laravel/core',
            'inertia-react/core',
            'laravel/core',
            'laravel/v13',
            'pest/core',
            'php',
            'pint/core',
            'tests',
        ],
    ],

];
