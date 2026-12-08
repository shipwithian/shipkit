<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Guarded models
    |--------------------------------------------------------------------------
    |
    | The application's Role, Permission, and User models. ShipKit reads them from here instead of
    | assuming class names, and refuses to boot when a mapped model does not use GuardsInvariants.
    |
    */

    'models' => [
        'role' => null,
        'permission' => null,
        'user' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Architecture exceptions
    |--------------------------------------------------------------------------
    |
    | Deliberate departures from ShipKit's architecture checks, each with the reason, so they stay
    | visible and reviewable instead of being hidden by editing a check.
    |
    | features_using_framework_exceptions: features whose Actions and Queries report failures with
    | Laravel's own exceptions instead of named exceptions, keyed by feature.
    |
    | non_feature_folders: folders under app/Http/Controllers, app/Http/Requests, app/Http/Props, and tests/Feature
    | that are not named after a feature, keyed by parent directory, then folder.
    |
    | protected_marker_exceptions: files allowed to write is_protected, keyed by path, such as a test
    | that proves the marker cannot change. Application code never belongs here.
    |
    | audience_words: the project's own role names, such as barista, that AudienceNamingTest also
    | refuses in a route's path or name and in a page folder, besides admin, staff, manager, and the like.
    |
    | audience_exceptions: route paths or page folders that are a resource rather than an audience,
    | keyed by path, with the reason, such as 'staff' in an HR app whose staff members are the records.
    |
    | models_without_factories: models in app/Models that tests never build with a factory, keyed by
    | path, with the reason, such as a package's model created through its own API.
    |
    | unpaginated_index_pages: controllers whose index() may list every row, keyed by path, with the
    | reason, such as a list a fixed enum bounds.
    |
    | delivery_side_effects: controllers and MCP tools allowed to write or cause a side effect without
    | an Action, keyed by path, with the reason, such as a health check that dispatches its own event.
    |
    | raw_element_exceptions: frontend files allowed to hand-build a button, input, label, select,
    | textarea, table, or dialog instead of using its shadcn/ui primitive, keyed by path, with the
    | reason, such as a printable receipt styled for paper.
    |
    | long_frontend_files: files under resources/js allowed past FrontendFileLengthTest's limit
    | (200 lines for a page, 400 for any other file), keyed by path, with the reason.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Development processes
    |--------------------------------------------------------------------------
    |
    | mailpit: run Mailpit as the `mail` process of `composer dev` in a local environment where
    | the `mailpit` binary is installed. Point MAIL_PORT at 1025 and read mail at
    | http://localhost:8025. Set it to false to leave Mailpit out.
    |
    */

    'dev' => [
        'mailpit' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Workflow
    |--------------------------------------------------------------------------
    |
    | trunk: the one branch every change is pushed to, with `php artisan shipkit:ship`, read by the
    | `branches` rule, the skills, `shipkit:ship`, `shipkit:review` and `shipkit:doctor`. A project
    | sets it in its own config/shipkit.php from SHIPKIT_TRUNK.
    |
    */

    'workflow' => [
        'trunk' => 'main',
    ],

    /*
    |--------------------------------------------------------------------------
    | Sub-agents
    |--------------------------------------------------------------------------
    |
    | Overrides for the model and effort of ShipKit's Claude Code agents (shipkit-standards-reviewer,
    | shipkit-spec-reviewer, shipkit-explorer), keyed by agent name, which `shipkit:agents` applies
    | when it installs them into .claude/agents. For example:
    | 'shipkit-standards-reviewer' => ['model' => 'sonnet', 'effort' => 'medium'].
    |
    */

    'agents' => [],

    /*
    |--------------------------------------------------------------------------
    | Review
    |--------------------------------------------------------------------------
    |
    | `php artisan shipkit:review` runs review-diff on a range of commits in a fresh read-only
    | Claude Code session on this machine, on the user's own Claude plan. With --publish it sets a
    | shipkit/review commit status and files findings as a `review` issue. The session coordinates;
    | the two reviewers it spawns keep the model and effort their agent definitions pin.
    |
    */

    'review' => [
        'model' => 'sonnet',
        'effort' => 'low',
        'timeout' => 1800,
    ],

    /*
    |--------------------------------------------------------------------------
    | Ship
    |--------------------------------------------------------------------------
    |
    | `php artisan shipkit:ship` integrates the commits on the trunk, or on a short-lived local
    | branch, into the trunk: it rebases, runs `composer ci:check`, pushes, and then reviews what it
    | pushed. batch_lines: above this many changed lines (lock files and generated files aside) it
    | warns that the batch is too big to integrate safely. max_age_hours: when the oldest commit
    | being shipped is older than this, it warns that the work was held back too long. review: `now`
    | reviews right after the push, `later` leaves it to `php artisan shipkit:review`. The review
    | never blocks the push. review_issue_days: `shipkit:doctor` warns about an open `review` issue
    | older than this, because review findings are fixed in the next increment; 0 turns it off.
    |
    */

    'ship' => [
        'batch_lines' => 400,
        'max_age_hours' => 24,
        'review' => 'now',
        'review_issue_days' => 2,
    ],

    /*
    |--------------------------------------------------------------------------
    | Flags
    |--------------------------------------------------------------------------
    |
    | Flags in app/Flags switch merged but unfinished work on and off (`php artisan shipkit:flag`).
    | stale_days: `shipkit:doctor` warns about a flag added longer ago than this, because a flag is
    | for work in progress: remove it once it is on for everyone. 0 turns the warning off.
    |
    */

    'flags' => [
        'stale_days' => 30,
    ],

    'architecture' => [
        'features_using_framework_exceptions' => [],
        'non_feature_folders' => [],
        'protected_marker_exceptions' => [],
        'long_frontend_files' => [],
        'audience_words' => [],
        'audience_exceptions' => [],
        'raw_element_exceptions' => [],
        'models_without_factories' => [],
        'unpaginated_index_pages' => [],
        'delivery_side_effects' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Guarded cascades
    |--------------------------------------------------------------------------
    |
    | Cascading deletes on guarded tables that are deliberate, keyed by "table.column", with the
    | reason. A cascade deletes rows without running their guards, so it is only safe when the
    | parent owns those rows as parts of itself (a team and its memberships).
    |
    */

    'guarded_cascades' => [],

];
