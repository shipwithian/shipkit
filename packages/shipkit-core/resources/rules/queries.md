---
paths:
    - 'app/Queries/**'
---

# Queries

## Own one read per Query object

A Query object lives in `app/Queries/{Feature}/`, is named for what it returns, such as `{Model}ListQuery`, and exposes a single `handle()` method. It builds the Eloquent query behind one page, list, or API response.

## Accept trusted values and return models

Pass the trusted actor, parent model, and typed filters; never a Form Request. Apply ownership, tenant, filtering, and ordering constraints, and eager load the relationships and counts the response needs. Return models, a collection, or a paginator, not arrays shaped for the client.

## Resolve one record through the actor

A Query may also resolve a single record the actor owns, such as `ApiTokenQuery` finding one of the user's tokens. It looks the record up through the actor's relation (`$actor->tokens()->findOrFail($id)`) and lets `ModelNotFoundException` answer 404, so a record that belongs to someone else looks the same as one that does not exist.

## Search with SearchesText

A Query behind a list page takes its search and filters as nullable typed parameters, so its other callers pass nothing and get every row. For a search box, use `whereContains()` from `App\Concerns\SearchesText`: it matches any of the given columns, ignoring case, with `%` and `_` taken literally, on SQLite, MySQL, and Postgres alike.

## Never write

Query objects do not create, update, or delete records and do not dispatch side effects. That includes jobs, events, notifications, and cache writes; `ArchitectureTest` refuses them in `app/Queries`.
