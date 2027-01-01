<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Excluded guidelines
    |--------------------------------------------------------------------------
    |
    | Boost writes its guidelines into CLAUDE.md and AGENTS.md, which every agent session loads in
    | full. These are left out because a skill or a ShipKit rule says what this project needs of
    | them, and is loaded only when the work needs it.
    |
    */

    'guidelines' => [
        'exclude' => [
            'deployments',
            'inertia-laravel/core',
            'inertia-react/core',
            'laravel/core',
            'tests',
        ],
    ],

];
