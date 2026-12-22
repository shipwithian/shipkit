<?php

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;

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
        'role' => Role::class,
        'permission' => Permission::class,
        'user' => User::class,
    ],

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
    | Slow queries
    |--------------------------------------------------------------------------
    |
    | Log a warning when the queries of one request or job take longer than this in total, in
    | milliseconds. 0 turns it off.
    |
    */

    'slow_queries_ms' => (int) env('SHIPKIT_SLOW_QUERIES_MS', 500),

    /*
    |--------------------------------------------------------------------------
    | Workflow
    |--------------------------------------------------------------------------
    |
    | trunk: the one branch every change is pushed to, with `php artisan shipkit:ship`, read by the
    | `branches` rule, the skills, `shipkit:ship`, `shipkit:review` and `shipkit:doctor`. By default
    | there are no pull requests: each small increment is checked before the push, reviewed after
    | it, and deployed once CI passes on the trunk. `php artisan shipkit:doctor --fix` makes it
    | GitHub's default branch.
    |
    | require_approval: opt into pre-merge human approval (for compliance or onboarding juniors).
    | When true, `shipkit:doctor --fix` requires pull request approvals and passing CI checks on the
    | trunk, and `shipkit:ship` pushes a topic branch and opens or updates a pull request.
    | pull_requests: `shipkit:ship` pushes the current branch and opens or updates a pull request,
    | without requiring an approval. On by default in a Claude Code cloud session, where many
    | sessions work at once and each may push only its own branch.
    | approvals: required approving review count when `require_approval` is true.
    | approval_bypass_actors: optional GitHub ruleset bypass_actors entries (e.g. maintainers who
    | may still push directly to the trunk while others go through pull request approval).
    |
    */

    'workflow' => [
        'trunk' => env('SHIPKIT_TRUNK', 'main'),
        'require_approval' => (bool) env('SHIPKIT_REQUIRE_APPROVAL', false),
        'pull_requests' => (bool) env('SHIPKIT_PULL_REQUESTS', env('CLAUDE_CODE_REMOTE', false)),
        'approvals' => (int) env('SHIPKIT_APPROVALS', 1),
        'approval_bypass_actors' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Sub-agents
    |--------------------------------------------------------------------------
    |
    | Overrides for the model and effort of ShipKit's Claude Code agents, keyed by agent name, which
    | `php artisan shipkit:agents` applies when it installs them into .claude/agents. For example:
    | 'shipkit-standards-reviewer' => ['model' => 'sonnet', 'effort' => 'medium'].
    |
    */

    'agents' => [
        'shipkit-standards-reviewer' => ['model' => 'sonnet', 'effort' => 'medium'],
        'shipkit-spec-reviewer' => ['model' => 'sonnet', 'effort' => 'medium'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Review
    |--------------------------------------------------------------------------
    |
    | The session `php artisan shipkit:review` starts to run review-diff on a range of commits.
    | runner: `codex` (default) or `claude`. fallback: backup independent runner(s) to try when the
    | primary is missing or fails (such as hitting a usage limit), defaulting to `claude`; set to
    | `none` or `null` to disable. Accepts a single name, a comma-separated list, or an array.
    | `codex` runs the Standards and Spec axes in parallel as two isolated, read-only `codex exec`
    | calls (`--ignore-user-config` prevents personal `~/.codex/config.toml` defaults, MCP servers,
    | and hooks from affecting reviews); `claude` spawns the two reviewers pinned by their agent
    | definitions. `codex.model` and `codex.effort` default to `gpt-6-luna` at `medium` effort
    | (`SHIPKIT_REVIEW_CODEX_MODEL` / `SHIPKIT_REVIEW_CODEX_EFFORT`; set to `null` or `""` to use
    | Codex's built-in defaults).
    | `antigravity` is not supported yet (interactive print-mode sign-in, subprocess hang, and no
    | output-schema flag). An authoring session never stamps its own work with `shipkit/review`: if
    | every independent runner fails, `shipkit:review-audit` and `shipkit:doctor` remind you to
    | backfill once a runner is available.
    |
    */

    'review' => [
        'runner' => env('SHIPKIT_REVIEW_RUNNER', 'codex'),
        'fallback' => env('SHIPKIT_REVIEW_FALLBACK', 'claude'),
        'model' => 'sonnet',
        'effort' => 'low',
        'timeout' => 1800,
        'codex' => [
            'model' => env('SHIPKIT_REVIEW_CODEX_MODEL', 'gpt-6-luna'),
            'effort' => env('SHIPKIT_REVIEW_CODEX_EFFORT', 'medium'),
        ],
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
    | reviews locally right after the push, `ci` leaves the review to `.github/workflows/review.yml`
    | (funded by a team API key secret), and `later` leaves it to `php artisan shipkit:review`. The
    | review never blocks the push. review_issue_days: `shipkit:doctor` warns about an open `review`
    | issue older than this, because review findings are fixed in the next increment; 0 turns it off.
    |
    */

    'ship' => [
        'batch_lines' => 400,
        'max_age_hours' => 24,
        'review' => env('SHIPKIT_SHIP_REVIEW', 'now'),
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

    /*
    |--------------------------------------------------------------------------
    | Architecture exceptions
    |--------------------------------------------------------------------------
    |
    | Deliberate departures from ShipKit's architecture checks, each with the reason, so they stay
    | visible and reviewable instead of being hidden by editing a check.
    |
    */

    'architecture' => [
        'features_using_framework_exceptions' => [
            'Auth' => 'mirrors Fortify, which reports with validation and authorization exceptions',
        ],
        'non_feature_folders' => [
            'app/Http/Controllers' => ['Api' => 'versioned API controllers, grouped by version'],
            'app/Http/Requests' => ['Api' => 'versioned API requests, grouped by version'],
            'tests/Feature' => ['Mcp' => 'the MCP server as a whole: transport, rate limit, self-connect, and the confirmation pattern'],
        ],
        'protected_marker_exceptions' => [
            'tests/Feature/AccessControl/AccessControlInvariantsTest.php' => 'attempts to change the marker to prove the models refuse it',
        ],
        'long_frontend_files' => [],
        'audience_words' => [],
        'audience_exceptions' => [],
        'raw_element_exceptions' => [],
        'design_token_exceptions' => [
            'resources/js/pages/settings/partials/two-factor-setup-modal.tsx' => 'a QR code needs a white background to scan',
        ],
        'models_without_factories' => [
            'app/Models/OAuthClient.php' => 'Passport creates OAuth clients; tests use its ClientRepository',
            'app/Models/OAuthToken.php' => 'Passport issues tokens; tests create them through createToken() or the OAuth flow',
        ],
        'unpaginated_index_pages' => [],
        'delivery_side_effects' => [
            'app/Http/Controllers/Api/HealthCheckController.php' => 'dispatches DiagnosingHealth so the health check reports listeners, and changes no data',
        ],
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
