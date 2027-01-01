# ShipKit

ShipKit is an opinionated Laravel and React starter application for building new projects on top of a production-minded application foundation.

It is designed to be used as a **project template**, not installed as a Laravel package. Each project created from ShipKit becomes an independent application that can evolve around its own requirements.

> Stop rebuilding the foundation. Start building the product.

## Quick start

Create a new project with the Laravel installer. The command depends on which installer you have, so check its version first:

```bash
laravel --version
```

With the new installer (`Laravel CLI 0.x`, which asks whether you want PHP, Rust, or Go), pass `--php` to skip that question. It has no `--git` option, so start the repository yourself:

```bash
laravel new my-app --php --using=shipwithian/shipkit --npm
```

```bash
cd my-app && git init && git add -A && git commit -m "Initial commit"
```

With the older PHP installer (`Laravel Installer 5.x`):

```bash
laravel new my-app --using=shipwithian/shipkit --git --npm
```

```bash
cd my-app
```

Like Laravel's own starter kits, either command installs ShipKit's `main` branch. There are no releases to choose from: every push to `main` passes the same checks a new project runs, so `main` is always ready to start from. `--git` starts the project as a git repository and `--npm` installs and builds the frontend; both are optional.

Configure the new project's name, package, and database driver:

```bash
php artisan shipkit:init
```

Seed the access-control defaults:

```bash
php artisan db:seed
```

Start development:

```bash
composer dev
```

The installer copies ShipKit into `my-app`, creates `.env`, generates the application key, and runs the migrations. It also generates the agent skills for Claude Code, Codex, and Antigravity into `.claude/skills` and `.agents/skills`. Boost detects the React skill only once `node_modules` exists, so run `php artisan boost:update` once after the first `npm install`; `composer setup` does it in that order for you. Seeding adds the protected access-control defaults and a local Super Admin account.

Without the Laravel installer, `composer create-project shipwithian/shipkit:dev-main my-app` does the same. To start from GitHub instead, follow [Create a project from ShipKit](#create-a-project-from-shipkit), which also covers environment configuration and the checklist to run through before building features.

Like Laravel's own starter kits, ShipKit is copied into your project once and is then yours: the guards, the architecture checks, the `shipkit:*` commands, and the agent rules and skills are all ordinary code in the project, with no ShipKit package behind them. [Your project is yours](#your-project-is-yours) explains what that means for updates.

ShipKit ships as a single template: web authentication, roles and permissions, a versioned API, and an OAuth server are all included.

## Why ShipKit exists

Most applications need the same foundation before business development can begin: authentication, account security, authorization, layouts, navigation, testing, and architectural conventions.

ShipKit provides that foundation up front:

```text
Create from ShipKit
        ↓
Configure the project
        ↓
Start building business features
```

Laravel remains the framework. ShipKit is a maintained starting point, not a framework layered on top of Laravel.

## Included foundation

### Authentication and account security

Authentication is powered by Laravel Fortify and currently includes:

- Registration, login, and logout
- Password reset and password confirmation
- Email verification
- Profile and password management
- Two-factor authentication with recovery codes
- Passkey support
- Protected account deletion

The dashboard uses web/session authentication. API clients authenticate separately with Passport bearer tokens.

### API authentication

The API foundation includes:

- Versioned `/api/v1` authentication endpoints
- Personal access tokens with configurable expiration, created from the API or Settings → Security
- An OAuth 2.1 server, so other apps can ask a user for access through a consent screen
- API registration, login, logout, and current-user endpoints
- TOTP and recovery-code two-factor challenges
- API email verification and password reset flows
- Policy- and permission-based authorization
- A public `/api/up` health endpoint

The API does not replace the web dashboard authentication and does not enable stateful SPA cookie authentication.

#### Tokens, scopes, and connected apps

ShipKit uses [Laravel Passport](https://laravel.com/docs/passport). There are two kinds of access:

- **Personal access tokens** are for the user's own scripts and tools. API login, registration, and `POST /api/v1/tokens` return one, and Settings → Security creates, lists, and revokes them. Each expires after `PERSONAL_ACCESS_TOKEN_LIFETIME_DAYS` (90 by default) and its secret is shown once.
- **Connected apps** are other applications a user lets act for them. The app sends the user to `/oauth/authorize`; the user signs in (with two-factor authentication when enabled), sees a consent screen naming the app, the scopes it asks for, and the account it will act as, and approves or denies. The app then exchanges the code at `/oauth/token`. Access tokens last an hour and refresh tokens 30 days. Settings → Security lists connected apps and disconnects them.

Every `/api/v1` route requires the `api` scope, listed with its consent-screen description in `App\Enums\ApiScope`. Only the authorization-code (with PKCE for public clients), refresh-token, and personal-access grants are enabled.

Create a client for an app with `passport:client`. Use `--public` for an app that cannot keep a secret, such as a CLI, desktop, or mobile app; it must use PKCE:

```bash
php artisan passport:client --public
```

A password reset revokes every personal access token and every connected app's tokens, and deleting an account removes them.

#### Connect an AI client

ShipKit is an MCP server at `/mcp`. AI clients connect on their own: they find the app's sign-in through discovery, register themselves, open the consent screen, and keep refreshed tokens. Tools act as the signed-in user, through the same policies, Actions, and Queries as the web app. Users find the address and the steps for Claude and ChatGPT under Settings → AI assistants.

Visitors without an account can connect `/mcp/public`, whose read-only tools answer questions about the app, starting with `show_app_info`. Describe the app for it in `MCP_PUBLIC_DESCRIPTION`, which chat apps also show under a shared link to the landing page. A server marked `#[ForGuests]` takes only read-only tools, which ShipKit's checks enforce.

In Claude Code:

```bash
claude mcp add --transport http my-app https://my-app.example.com/mcp
```

```bash
claude mcp login my-app
```

In claude.ai or ChatGPT, add `https://my-app.example.com/mcp` as a custom connector. A client without OAuth support can send a personal access token instead, as `Authorization: Bearer <token>`:

```bash
curl -X POST https://my-app.example.com/mcp \
  -H 'Authorization: Bearer <token>' \
  -H 'Content-Type: application/json' \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}'
```

A client that registers itself may only redirect back to claude.ai, chatgpt.com, or localhost, so a look-alike site cannot register as a trusted client. To allow another client, add its origin to `MCP_REDIRECT_DOMAINS` (comma-separated, with scheme; a `*` is ignored, because it would let any site register as a trusted client), and for a desktop client with its own URL scheme, such as Cursor, add the scheme to `custom_schemes` in `config/mcp.php`.

The connected client then appears under Settings → AI assistants → Connected apps, where the user can disconnect it. Its token works on `/mcp` only, never on `/api/v1`. The first tools are `show_my_profile`, `update_my_profile`, and `list_roles`; a feature adds its own in `app/Mcp/Tools/{Feature}`, following the `mcp` rule, and a tool that costs money or cannot be undone confirms with the user before acting.

#### Passport keys

Passport signs tokens with a key pair. `composer setup` and project creation run `php artisan passport:keys`, which writes `storage/oauth-private.key` and `storage/oauth-public.key` (both gitignored). In production, set `PASSPORT_PRIVATE_KEY` and `PASSPORT_PUBLIC_KEY` instead, or run `passport:keys` once on the server. Keep the same keys across deploys: new keys invalidate every issued token.

### Roles and permissions

Authorization is powered by Spatie Laravel Permission. Its pages live in Settings (`/settings/users`, `/settings/roles`, `/settings/permissions`), each shown only to who may open it, so the main sidebar stays free for the app's own work. It currently includes:

- A protected, environment-configured Super Admin account
- Protected system roles and permissions
- Role resource management
- Permission resource management
- A dedicated role-permission assignment interface
- A Users page that assigns roles to users, gated by `assign roles`. Adding or removing a role requires holding every permission in it, so nobody can grant more access than they have; holders of `assign permissions` are exempt, since they can already change any role
- Navigation and controls shown from abilities the server computes with the same policies
- Policy-based backend authorization

ShipKit does **not** include general user administration, such as creating, editing, or deleting users. Add it when a project's requirements are known.

### Application interface

The application includes an Inertia and React interface with:

- Responsive application layouts and navigation
- Light and dark appearance modes
- Typed Wayfinder routes and controller actions
- Shared authenticated user and server-computed abilities
- TypeScript types for every page payload, generated from PHP
- Reusable form, dialog, table, badge, and feedback patterns

## Technology

| Area               | Technology                                |
| ------------------ | ----------------------------------------- |
| Backend            | Laravel 13, PHP 8.3+                      |
| Frontend           | React 19, TypeScript, Inertia.js 3        |
| Styling            | Tailwind CSS 4                            |
| Authentication     | Laravel Fortify                           |
| API authentication | Laravel Passport (OAuth 2.1)              |
| Authorization      | Spatie Laravel Permission                 |
| Typed routes       | Laravel Wayfinder                         |
| Frontend tooling   | Vite+                                     |
| Testing            | Pest                                      |
| Code quality       | PHPStan, Laravel Pint, Rector, TypeScript |

Exact dependency constraints are maintained in `composer.json` and `package.json`.

## Architecture

ShipKit is a standard Laravel application: the folders of Laravel's React starter kit, with Actions for writes, Query objects for reads, and models that guard their own invariants. Pest architecture tests keep it that way.

```text
app/
├── Actions/
│   ├── Fortify/          Fortify's own actions, as Laravel ships them
│   ├── AccessControl/    roles, permissions, role assignment
│   ├── Auth/             API login, two-factor challenges, tokens, verification
│   └── Settings/         profile, password, account deletion
├── Queries/              one folder per feature, like Actions
├── Models/               User, Role, Permission, and their pivots
├── Policies/
├── Exceptions/           one named exception per broken business rule
└── Http/                 controllers, Form Requests, Inertia props, API resources
```

A feature, such as `AccessControl`, uses one name everywhere: `app/Actions/AccessControl`, `app/Queries/AccessControl`, `app/Http/Controllers/AccessControl`, and `tests/Feature/AccessControl`.

The write flow is:

```text
HTTP request
    ↓
Form Request (validates)
    ↓
Controller (authorizes)
    ↓
Action
    ↓
Eloquent model (ensure...() invariants)
    ↓
Database
```

Reads follow the same path with a Query object in place of the Form Request and Action.

Responsibilities are intentionally separated:

- **Form Requests** validate and normalize input.
- **Controllers** authorize the request, invoke an Action or Query object, and return the response. They do not query the database directly.
- **Policies** map application abilities to user permissions.
- **Actions** perform named workflows and enforce business rules that span several models.
- **Query objects** own the Eloquent query behind each page, list, or API response.
- **Eloquent models** own persistence, relationships, casts, and `ensure...()` methods that protect their own state on every write.
- **Named exceptions** describe each broken business rule and render as validation errors.
- **React pages** present server-provided state and improve usability without replacing backend authorization.

There are no repositories, mappers, or separate domain entities: Fortify, Passport, Spatie Permission, and the Gate all work with Eloquent models, and so does ShipKit.

The rules are checked by `tests/ShipKit/ArchitectureTest.php`, including that each class sits in its standard folder, and each feature's vocabulary and invariants are documented for agents in `.ai/rules/features/`. For the complete architecture guidance, see [`.ai/guidelines/shipkit/architecture.md`](.ai/guidelines/shipkit/architecture.md).

For the story of how this architecture was chosen, and how it was evaluated by letting agents build real features unaided, see [How ShipKit was built](docs/how-shipkit-was-built.md).

## Agent skills

ShipKit's skills live in `.ai/skills/`, its path rules in `.ai/rules/`, and its architecture guideline in `.ai/guidelines/shipkit/`, all the project's own to change. `php artisan boost:update` syncs them to Claude Code, Codex, and Antigravity alongside Laravel Boost's package skills. `composer setup` runs it, so a fresh clone gets the skills along with the committed `boost.json`, `.mcp.json`, `CLAUDE.md`, and `AGENTS.md`. After editing `.ai/guidelines`, run `php artisan boost:update` and commit the regenerated `CLAUDE.md` and `AGENTS.md`; `AgentToolingTest` fails until you do.

| Skill                                | Use it to                                                                                      |
| ------------------------------------ | ---------------------------------------------------------------------------------------------- |
| `new-feature`                        | Create a feature, starting from `php artisan make:feature-resource` when it keeps a list       |
| `parallel-build`                     | Build several slices at once, one agent and one worktree each                                  |
| `recipes`                            | Build photos, private links, large uploads, unsubscribing, and boards the proven way           |
| `to-spec`, `to-tickets`, `implement` | Turn a conversation into a GitHub issue spec, split it into tickets, and build them test-first |
| `review-diff`                        | Review a branch against the `.ai` rules and its originating issue                              |
| `diagnosing-bugs`                    | Debug with a red-capable feedback loop before hypothesising                                    |
| `verify-app`                         | Drive an isolated copy of the app over HTTP and capture evidence                               |
| `domain-modeling`, `grilling`        | Sharpen a feature's language into `.ai/rules/features/`                                        |
| `retro`, `correct`                   | Turn repeated agent mistakes into checks                                                       |
| `writing-for-agents`, `handoff`      | Write agent documents; hand work to a fresh session                                            |

Several skills are adapted from [mattpocock/skills](https://github.com/mattpocock/skills) and [pstack](https://github.com/cursor/plugins/tree/main/pstack), both MIT licensed. Each adapted skill keeps its upstream `LICENSE` and names its source in `metadata.source`. To update one, compare it with the upstream file, re-apply the ShipKit adaptations (`.ai/rules` paths, GitHub Issues, Pest, `composer ci:check`), and keep the license. `tests/Feature/AgentToolingTest.php` checks that every skill has valid frontmatter, its license, and only references paths, commands, and links that exist.

## Authorization conventions

ShipKit authorization is permission-based:

- There is no Super Admin Gate bypass.
- Policies use permission checks rather than role-name checks.
- Controllers explicitly authorize protected operations through policies.
- Form Requests remain validation-only.
- Routes use authentication and verification middleware, not permission middleware.
- Access-control records use the `web` guard.

The Super Admin role has no special runtime behavior. Its access comes exclusively from its seeded permissions.

### Permission names

A permission covering the standard resource-controller operations uses:

```text
manage {plural resource} resource
```

Current examples:

```text
manage roles resource
manage permissions resource
```

A workflow outside standard resource management receives its own verb permission:

```text
assign permissions
assign roles
```

This keeps resource CRUD access independent from specific business operations.

### Protected records

System users, roles, and permissions may be marked as protected. Protection is a system invariant rather than an actor permission, so it cannot be bypassed by assigning broader permissions:

- Protected roles and permissions cannot be renamed or deleted, and protected users cannot be deleted.
- A protected role keeps its protected permissions, and the last Super Admin cannot lose the role.
- The protected marker never changes after a record is created, in either direction.

Only the access-control bootstrap (`BootstrapAccessControlAction`), which the access-control seeder calls, creates protected records. Seeding:

- Creates the missing system permissions, the Super Admin role, and the Super Admin account, protected from the start
- Gives the Super Admin role its system permissions and the account its role, keeping any other permissions the role holds
- Stops with `SystemRecordIsNotProtected` when a record with a system name exists without protection, instead of adopting it
- Can be run repeatedly without duplicating or rewriting system records

### Design system

Colours, radius, and font live in `resources/css/app.css`; change them there to rebrand every screen. `composer ci:check` fails when text or focus rings in either theme drop below WCAG contrast, when a screen uses a colour outside the theme, or when a field's error is not tied to its control. [`.ai/rules/design.md`](.ai/rules/design.md) holds the rest: how to choose a direction instead of generic defaults, and how forms, states, motion, and copy work.

### Frontend abilities contract

The frontend never reads permission names. Each page receives the abilities its controls need, computed on the server with `Gate::allows()` against the same policy ability the controller authorizes, and the shared `auth` prop carries the navigation abilities:

```ts
export type AuthProps = {
    readonly user: AuthUser | null;
    readonly can: NavigationAbilities;
};

export type NavigationAbilities = {
    readonly viewRoles: boolean;
    readonly viewPermissions: boolean;
    readonly viewUsers: boolean;
};
```

These types are generated from the PHP props classes by `composer types:generate`. A page shows a control only when its `can` says so, such as `can.create` or `role.can.update`; `FrontendAbilitiesTest` fails on a permission-name check like `permissions.includes('...')`. The abilities improve the interface; backend policies remain the authoritative security boundary.

## Create a project from ShipKit

The Laravel installer flow in [Quick start](#quick-start) is the shortest path. The steps below create the project from the GitHub repository instead and apply to both flows from step 3 onward.

### 1. Create an independent repository

Create an empty repository for the new project on GitHub. Do not fork ShipKit or initialize the new repository with a README, license, or `.gitignore`.

Clone ShipKit's `main` branch, or use GitHub's **Use this template** button, which copies it:

```bash
git clone --depth 1 https://github.com/shipwithian/shipkit.git YOUR_PROJECT
cd YOUR_PROJECT
```

Remove the template Git history, initialize the project's own repository, and push it to the empty remote:

Run the following while inside the newly cloned `YOUR_PROJECT` directory. It removes the template history so the project can establish its own independent version sequence.

```bash
rm -rf .git
git init -b main
git add .
git commit -m "chore: initialize project from ShipKit"
git remote add origin https://github.com/YOUR_GITHUB_OWNER/YOUR_PROJECT.git
git push -u origin main
```

The generated repository is now independent from ShipKit. Its version sequence and release tags should be established separately from the template. Next, set up the trunk and the deploy: see [Trunk and deploys](#trunk-and-deploys).

### 2. Install and initialize the application

Run the project setup script:

```bash
composer setup
```

`composer setup` creates `.env` from `.env.example` when it is missing, generates the application key, runs migrations, installs PHP and frontend dependencies, and creates a production frontend build. If the project needs non-default database settings before the first migration, create and configure `.env` before running setup; otherwise let the setup script create it.

### 3. Configure the environment and seed defaults

Run `php artisan shipkit:init` to set the project's Composer package name, `APP_NAME`, `APP_URL`, and database driver (`sqlite` or `pgsql`), then review the generated `.env` file:

```env
APP_NAME="Your Project"
APP_URL=http://localhost:8000

SUPER_ADMIN_NAME="Your Name"
SUPER_ADMIN_EMAIL=you@example.com
SUPER_ADMIN_PASSWORD=use-a-unique-password
```

The example Super Admin credentials are for local setup only. Replace them before seeding a real environment or deploying the application.

Also review `PERSONAL_ACCESS_TOKEN_LIFETIME_DAYS` and the API authentication routes before exposing the application to API clients.

SQLite is configured by default. Update the `DB_*` variables before setup if the project will use PostgreSQL. ShipKit supports SQLite and PostgreSQL; CI proves its row-lock guards on PostgreSQL only.

To serve the public site and the signed-in app from different hosts, set `PUBLIC_DOMAIN` (the landing page and the public MCP server) and `APP_DOMAIN` (sign-in, the app, the API, and the signed-in MCP server), such as `example.com` and `app.example.com`. Leave them unset to serve everything from one host. `App\Support\AppDomains` scopes the routes, and links between the two hosts load as full pages. By default passkeys belong to `APP_DOMAIN`, where people sign in; set `PASSKEYS_RELYING_PARTY_ID` to the shared parent domain if passkeys should work on both.

Seed the protected access-control defaults:

```bash
php artisan migrate --seed
```

### 4. Start development

```bash
composer dev
```

The development command starts the configured Laravel and frontend development processes.

Local mail goes to [Mailpit](https://mailpit.axllent.org) on `127.0.0.1:1025`. When the `mailpit` binary is installed (`brew install mailpit`), `composer dev` runs it as the `mail` process (registered by `App\Providers\ShipKitServiceProvider`; set `dev.mailpit` to `false` in `config/shipkit.php` to turn it off), and verification, password reset, and other emails land in the inbox at http://localhost:8025. Without Mailpit, set `MAIL_MAILER=log` to write emails to `storage/logs/laravel.log` instead. Tests always use the `array` mailer.

## Trunk and deploys

A ShipKit project has one branch, `main`, and no pull requests. Every change reaches it as a small increment:

```mermaid
flowchart LR
    A["1. Ask for a change"] --> B["2. The agent writes its plan into the feature's rule file"]
    B --> D["3. Own worktree: build & test"]
    D --> E["4. Ship when green"]
    E --> F["5. Auto-review & deploy"]
    F --> G["6. You review in production"]
    G -- "Something to fix" --> A
```

- **Your request is the go-ahead.** "Build an announcements feature" is planned, built, tested, shipped, and shown without stopping in between. The agent decides what it can undo and lists it as assumed; it stops only for what it cannot, such as losing data, messaging real people, or a new dependency. Say "plan first" when you want to talk it through. Small work skips planning.
- **Several agents at once.** Ask for it, or ask for something large: with the `parallel-build` skill one agent leads, ships the shared base, gives each builder a slice and a worktree, and ships what comes back. Unrelated features can also run as separate sessions.
- **One session, one change, one worktree.** The agent runs `php artisan shipkit:worktree {name}`, which cuts a branch from the latest `main` with its own dependencies and database, so several sessions build at once. Each ships as soon as its checks pass; when `main` moved, it rebases and checks again, and a change that disagrees with what is already there adapts to it.
- **You review in production.** After the deploy, the agent shows a table of what changed and where to see it. Set `SHIPKIT_PRODUCTION_URL` so it can link there, and open a new session for anything you want fixed.
- **Large, multi-session, or unattended features (optional):** use `to-spec` → `to-tickets` → `implement`, tracked in GitHub Issues.

The idea is trunk-based development:

- **Big batches are the danger, not the trunk.** Small increments, validated often, are what keep a system robust, and integrating them often surfaces bugs while they are still small.
- **The trunk is always deployable** because every check runs before every push and CI decides every deploy. That is engineering, not process.
- **The review is feedback, not a gate.** It runs after the push, in a fresh session that did not write the code. It checks the code against the project's rules and the ticket, and flags any check that was weakened. Its findings are fixed in the next increment.

Agents follow the same flow: it is in the guidelines every session loads and in the `branches` rule.

### Set it up once

The flow needs three things on the machine that ships: `git` with the project pushed to a GitHub repository, the [GitHub CLI](https://cli.github.com) signed in (`gh auth login`), and the configured review runner (`shipkit.review.runner`, or `SHIPKIT_REVIEW_RUNNER`): [Codex](https://developers.openai.com/codex) by default (`codex`), falling back to [Claude Code](https://code.claude.com) (`claude`, configurable via `SHIPKIT_REVIEW_FALLBACK`). Antigravity CLI is not supported as a review runner yet (its print mode requires interactive sign-in, has an open subprocess hang issue, and has no JSON schema flag); Antigravity users can keep `codex` or `claude` as the reviewer. Then run:

```bash
php artisan shipkit:doctor --fix # one-time repo-owner setup
```

Collaborators do not need `--fix` or any local git hooks: after `composer setup` and `gh auth login`, run `php artisan shipkit:doctor` to verify your local setup (and `php artisan boost:install` if you use an editor outside `boost.json`).

Repeat it until it passes. It checks everything the flow relies on and says how to fix what it cannot fix itself. What it can fix, it lists first and asks before changing anything: it makes `main` the default branch, adds a ruleset that blocks deleting and force-pushing `main`, creates the `review` label, and installs ShipKit's agent definitions. Creating a ruleset needs admin rights on the repository, and on a private repository a GitHub plan that offers rulesets.

`shipkit:ship` checks the same tools before it does anything, so a push never goes out without the review that should follow it.

Doctor also warns when CI has no deploy hook, because CI then deploys nothing. In Laravel Cloud, open the production environment's Settings → Deployments, turn off push to deploy, turn on the deploy hook, and store its URL as a repository secret:

```bash
gh secret set LARAVEL_CLOUD_DEPLOY_HOOK
```

The `tests` workflow's `deploy` job calls it with the exact commit CI tested, once every check passes. If the app deploys another way, call that host from the same job instead.

### Every day

```mermaid
flowchart TD
    subgraph phase1["1. Start & Plan"]
        open["Open AI session"] --> reviewCheck{"Your push has a 'review' issue?"}
        reviewCheck -- Yes --> fixReview["Fix review findings first"]
        reviewCheck -- No --> scope{"Work size?"}
        scope -- "Small tweak" --> ready["Skip planning"]
        scope -- "New feature" --> plan["Plan in the rule file"]
        scope -- "Large feature" --> spec["Slices for parallel agents"]
    end

    fixReview --> build
    ready --> build
    plan --> build
    spec --> build

    subgraph phase2["2. Build & Ship"]
        build["Build & test increment"] --> ship["php artisan shipkit:ship"]
        ship --> checks{"composer ci:check, browser tests"}
        checks -- "Red: fix & retry" --> build
        checks -- Green --> push["Push to main"]
    end

    subgraph phase3["3. After Push"]
        push --> ci["GitHub Actions CI -> Deploy"]
        push --> review["Fresh AI review (Codex / Claude)"]
        review -- Clean --> done["Done"]
        review -- Findings --> issue["Opens 'review' issue (fix next)"]
    end
```

Agents do this themselves. By hand, commit one working step at a time on `main`, or in a worktree, each with its test, and reference the ticket in the message ("Refs #41"). Then ship it:

```bash
php artisan shipkit:ship
```

It rebases onto `origin/main`, runs `composer ci:check`, and the browser tests when the frontend changed, and pushes only when every check is green. Worktrees of the same clone take turns, so several agents can ship without racing each other. Then it reviews what it pushed with the `review-diff` skill in a fresh read-only session on your machine using the configured runner (`claude` spawns the two reviewer sub-agents; `codex` runs the Standards and Spec axes as two read-only `codex exec` calls; nothing runs in CI). It sets the `shipkit/review` status on the commit, and files any findings as one issue labelled `review`. From a branch, it pushes to `main` and never pushes the branch itself. It also refuses commits that delete, thin, or skip a test `.ai/rules/enforcement.md` pairs with a rule, unless a commit names the test and says why with a `Weakens-check: <TestName> <reason>` trailer, and CI checks the same on every push. It warns when a batch grows past 400 changed lines, or when its oldest commit is more than a day old: ship smaller, and ship at least daily.

Fix open `review` issues before new work:

```bash
gh issue list --label review --state open
```

To review commits yourself, without publishing anything:

```bash
php artisan shipkit:review
```

### When something breaks

Revert first, then fix forward. A fix is just the next increment:

```bash
git revert <sha>
```

```bash
php artisan shipkit:ship
```

### Unfinished work

Work that is not ready for users ships switched off, behind a flag, instead of waiting on a branch. A flag is a [Laravel Pennant](https://laravel.com/docs/pennant) class in `app/Flags` that extends `App\Support\Flags\Flag`, and it starts off:

```php
#[Name('new-checkout')]
final class NewCheckout extends Flag {}
```

Check it with `Feature::for($user)->active(NewCheckout::class)`, or `flags['new-checkout']` in a page. Try it in production yourself, then switch it on for everyone:

```bash
php artisan shipkit:flag new-checkout on --user=1
```

```bash
php artisan shipkit:flag new-checkout on
```

Every flag must be named in a test, and CI runs the suite a second time with every flag on, so both states stay green. Once a flag is on for everyone, remove it and the code behind its off state; `shipkit:doctor` reminds you after 30 days.

### Release

A release is a version tag on `main`. There is nothing to merge: `main` is always what would ship.

## New-project checklist

Before starting business features:

- [ ] Create the project with the Laravel installer, or initialize an empty repository from ShipKit's `main`.
- [ ] Run `php artisan shipkit:doctor --fix` until it passes, and make CI decide the deploy with the host's deploy hook ([Trunk and deploys](#trunk-and-deploys)).
- [ ] Update `APP_NAME`, `APP_URL`, and project branding.
- [ ] Update the root package name, description, and keywords in `composer.json`.
- [ ] Replace the placeholder landing page copy in `resources/js/pages/welcome/partials/content.ts`, and describe the app in `MCP_PUBLIC_DESCRIPTION`.
- [ ] Configure the database, mail, cache, session, queue, and filesystem for the project.
- [ ] Turn on the host's scheduler (`php artisan schedule:run` every minute), which deletes expired tokens, old failed jobs, and unusable invite links each day.
- [ ] Set unique `SUPER_ADMIN_NAME`, `SUPER_ADMIN_EMAIL`, and `SUPER_ADMIN_PASSWORD` values.
- [ ] Run migrations and seed the access-control defaults.
- [ ] Sign in as the Super Admin and verify role and permission management.
- [ ] Review token lifetimes, API policies, and bearer-token flows, or remove the API routes if the project does not need them.
- [ ] Provide stable Passport keys in production (`PASSPORT_PRIVATE_KEY` and `PASSPORT_PUBLIC_KEY`).
- [ ] Establish the project's independent semantic-version sequence and release tags.
- [ ] Run the automated quality checks and production build.
- [ ] Update this README with the project's business purpose and capabilities.

## Development commands

Start local development:

```bash
composer dev
```

Run PHP formatting, static analysis, and the test suite:

```bash
composer test
```

Run the complete CI-oriented check:

```bash
composer ci:check
```

Run the browser tests, which build the frontend and drive it in Chromium (install it once with `npx playwright install --only-shell chromium`):

```bash
composer test:browser
```

Preview pending Laravel upgrade transformations:

```bash
composer rector:check
```

Apply configured Laravel upgrade transformations:

```bash
composer rector
```

Check frontend formatting and lint rules:

```bash
npm run check
```

Check TypeScript:

```bash
npm run types:check
```

Create a production build:

```bash
npm run build
```

When working on a focused change, run the narrowest relevant Pest tests first, then run the complete checks before handing the work off.

`composer fix` runs Rector, Pint, and the JS and markdown formatter in one step; review its diff, then run `composer ci:check`. Rector is configured only for composer-version-aware Laravel upgrades. Run it deliberately after PHP or Laravel dependency upgrades, review every generated diff, and then run Pint, PHPStan, and the test suite. Rector is not used as an automatic formatter or as a replacement for code review.

## Extending a generated project

Start with the application's business capabilities rather than adding more foundation layers. Give each capability with its own vocabulary and invariants a feature with `php artisan make:feature {Name}`: its Actions in `app/Actions/{Feature}`, its Queries in `app/Queries/{Feature}`, and a rule file in `.ai/rules/features/`. `php artisan make:feature-permissions {Name} 'manage ... resource'` then writes its permissions, their seeder, and the migration that gets them into production. When the feature keeps a list, `php artisan make:feature-resource Suppliers Supplier name:string email:email:optional notes:text:optional` does all of that and writes the working feature too: table, model, policy, Actions, Queries, page, AI-client tools, and tests. The architecture checks in `tests/ShipKit` discover every feature and cover it without changes.

For example, an ecommerce project might add products, orders, payments, and inventory. A community-management project might add residents, households, certificates, and programs. Those features belong to their individual applications, not to ShipKit.

Project-specific permissions should follow the same resource-versus-workflow distinction used by the foundation:

```text
manage products resource
manage orders resource
approve orders
cancel orders
```

## What belongs in ShipKit

A capability is a good candidate for ShipKit when it is broadly useful across applications and establishes a reusable application foundation. Examples include:

- Authentication and account security
- General authorization infrastructure
- Application layouts and navigation
- Shared architecture and testing conventions
- Common development and quality tooling

Business-specific features—such as products, orders, students, residents, appointments, or invoices—belong in the generated project.

## When to create a package

ShipKit itself remains a starter application. Consider extracting a Laravel package when a capability:

- Is reused across multiple applications
- Behaves substantially the same in each application
- Has a clear, isolated responsibility
- Should receive updates independently from the ShipKit template

Do not introduce a package solely to avoid keeping application-level code in the application.

## Your project is yours

ShipKit works like Laravel's React starter kit: `laravel new` copies it into your project once, and from then on every file is yours. There is no ShipKit package to update and no command that pulls later ShipKit changes into your code, so a new ShipKit release never changes or breaks an existing project.

That includes the guardrails. The architecture checks in `tests/ShipKit`, the guard traits and builder in `app/Concerns` and `app/Support/Eloquent`, the `shipkit:*` commands in `app/Console/Commands`, and the rules and skills in `.ai` are the project's own code. Change them like any other code: deliberately, with the reason in the commit message. `shipkit:checks` still refuses a commit that removes or skips a test listed in `.ai/rules/enforcement.md` unless it carries a `Weakens-check: <TestName> <reason>` trailer, so an agent cannot quietly loosen a check to get a change through.

ShipKit has no releases to track. When something newer on ShipKit's `main` is worth having, such as a new check or a fix, read its commit and copy the change across by hand, the same way you would adopt a change from Laravel's starter kits.

## Bringing improvements back to ShipKit

Projects created from ShipKit do not receive later changes, as [Your project is yours](#your-project-is-yours) describes. They are independent repositories by design.

When a downstream project discovers a better pattern:

1. Decide whether the improvement is generic or project-specific.
2. Implement generic improvements in ShipKit for future projects.
3. Backport the change manually to existing projects when it is valuable.

This keeps generated applications stable while allowing the template to improve over time.

## Guiding principle

> Start Laravel-native. Extract complexity only when the domain requires it.

ShipKit optimizes for clarity, maintainability, testability, fast development, and low architectural overhead while leaving room for stronger domain boundaries when an application genuinely needs them.
