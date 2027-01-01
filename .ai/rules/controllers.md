---
paths:
    - 'app/Http/Controllers/**'
---

# Controllers

## Centralize authorization in controllers and policies

Call `Gate::authorize()` explicitly at the beginning of every protected controller action. Reading the actor (`$user = $request->user();`) may come first; nothing else may. `tests/Feature/RouteAuthorizationTest.php` checks every action behind `auth` middleware. An authenticated action that genuinely needs no authorization goes in its `ACTIONS_WITHOUT_GATE` list with the reason. Policies define the actor permission requirements; controllers remain the authorization entry point.

## Keep Eloquent queries out of controllers

Controllers do not call `{Model}::query()`, build relationship queries, or use `DB`. Reads go through a Query object in `app/Queries/{Feature}`, and every write or side effect goes through an Action in `app/Actions/{Feature}`: saving, updating, or deleting a model or its relations, a notification, mail, a password reset link, or an event. A small model method such as `$order->archive()`, or a static one on the model class, is called from the Action or Query, never from the controller or an MCP tool. `ArchitectureTest` refuses these calls in controllers and MCP tools; a deliberate exception is listed in `shipkit.architecture.delivery_side_effects` with its reason. Do not catch `DomainException`s; they render as validation errors. Route model binding, and `loadMissing()` on an already-resolved model to shape a response, are allowed.

## Group controllers by feature

Place web controllers in `app/Http/Controllers/{Feature}/`, named exactly after a feature folder in `app/Actions` or `app/Queries`, and versioned API controllers in `app/Http/Controllers/Api/V{n}/`. `ArchitectureTest` rejects any other folder.

## Shape Inertia props explicitly

Pass `Inertia::render()` a typed props object, `new {Page}Props(...)`, whose item classes map each model field explicitly; `responses.md` describes the classes. Never pass an array or a raw model as props.

## Give a page people share a link preview

A page anyone may open without an account, such as a product or an article, tells chat apps and social networks what to show for its link:

```php
return Inertia::render('products/show', new ProductShowProps(...))
    ->withViewData('linkPreview', new LinkPreview(
        title: $product->name,
        url: route('products.show', $product),
        description: $product->summary,
        image: url($product->photoUrl()),
    ));
```

`app.blade.php` writes the tags on the server, because those apps do not run the page's scripts; a tag in the page's `<Head>` never reaches them. A page behind sign-in, an invite, or a private link gets no preview: its title and picture would show to everyone in the chat. `tests/Feature/LinkPreviewTest.php` covers the landing page, and that an invite and a signed-in page have none; which pages may have one is for review.
