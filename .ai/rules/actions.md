---
paths:
    - 'app/Actions/**'
---

# Actions

## Choose an Action for a workflow

Use an Action when the operation creates a record, changes state, coordinates several models or systems, needs a transaction, or deserves its own test. Keep a small change to one model's own values as a method on that model.

## Represent one named use case

Each Action is one workflow named `{Verb}{Model}Action` in `app/Actions/{Feature}/`, with a single public `handle()` method. Do not create catch-all classes with unrelated methods. A helper two Actions or Queries share goes on the model (a scope, or a small static such as `OAuthClient::personalAccessIds()`) or in a service in `app/Services`, never as a second public method another class calls. When `handle()` takes a user, the first one is the acting user and is named `$actor`. `ArchitectureTest` checks both. `app/Actions/Fortify` holds Fortify's own actions, which keep Fortify's names and methods.

## Receive the acting user as a parameter

An Action or Query that needs to know who is acting takes the user as an explicit first parameter named `$actor`, and the controller passes `$request->user()`. Domain code never reads `auth()`, `Auth::user()`, `request()`, or `session()`, so a console command, job, or test supplies the actor the same way a controller does. The same holds for services, jobs, listeners, notifications, console commands, and MCP support classes: `ArchitectureTest` scans them all, and a job or listener receives the actor as a constructor or event property.

## Stay independent of HTTP

Accept the specific typed values and trusted models the operation needs; never a Form Request. Never return a redirect, JSON, or other HTTP response.

## Enforce invariants independently of authorization

Check protected-record, ownership, in-use, and similar business rules before the change so console commands, jobs, and other non-HTTP callers cannot bypass them. A rule about one model's own state is an `ensure...()` method on the model, run by its `GuardsInvariants` guards so the Action only needs to save or delete; a rule spanning several models stays in the Action. Throw a named exception extending `App\Exceptions\DomainException`, never `ValidationException`. Policies decide whether the actor may attempt the operation; the invariant decides whether it is valid.

## Own the transaction for multi-step writes

Wrap writes that must commit or roll back together in one transaction inside the Action. Dispatch events, notifications, and other side effects only after it succeeds.

## Run only the reads the write needs

An Action may run the queries its own write needs, such as looking up the record it is about to change. Reuse a Query object from an Action only when the page or API response needs the same read.
