# Private links

A page someone opens with a secret address, without an account: a client's progress, an order's status, a shared report. The address is the key. `App\Models\InviteLink` and its controllers already work this way: copy their shape.

## Keep the token twice

Store it encrypted, so the owner can copy the link again, and as a SHA-256 hash with a unique index, so it can be looked up. Hide both from serialization. A leaked database then opens nothing without the app key.

```php
$token = Str::random(40);

$client->link_token = $token;                         // cast: 'encrypted'
$client->link_token_hash = hash('sha256', $token);    // unique
```

Replacing a link is one Action that writes a new pair, so the old address stops working at once. Offer it beside the copy button: links get forwarded.

## Find everything through the link

There is no signed-in user, so no policy can help. One Query turns the token into its owner, and every other record is looked up **among that owner's own**, never by id alone:

```php
$client = $portalClient->handle($token);              // null when unknown, replaced, or closed

if ($client === null) {
    return $this->linkNotWorking($request);
}

$project = $client->projects->find($projectId) ?? abort(404);
```

- **One answer to every dead link.** Unknown, replaced, and closed links get the same page and a 404, so the answer reveals nothing. Put it in a trait in `app/Concerns` that the controllers share.
- **Expose less than the staff page does.** The page has its own props class listing each field. Leave out internal notes, staff emails, and other clients.
- **Never put the token in a log or an analytics call.**

## Protect the address

```php
Route::middleware([KeepLinkPrivate::class, 'throttle:portal'])->prefix('portal/{token}')->group(...);
```

`App\Http\Middleware\KeepLinkPrivate` stops the page being stored, listed by search engines, or named to other sites through the referrer; `bootstrap/app.php` already places it outside the throttle. Add a per-address limiter, 60 a minute for reading and fewer for forms. Forms on the page stay under the CSRF check, which works for guests too.

The page sends no referrer, so after a validation error Laravel goes back to whatever page the browser opened last. Give each of its Form Requests a `getRedirectUrl()` that returns the private page, as `App\Http\Requests\AccessControl\AcceptInviteLinkRequest` does.

## Prove

- The page opens signed out, with the three private headers, also on the throttled answer.
- Unknown, replaced, and closed links give identical 404 pages.
- Another client's record under this client's link gives a 404, for reading and for every form.
- The page's props contain no field that is meant for staff.
- A mistake in a form returns to the private page, also after another page was opened in between.
- Replacing the link stops the old address.
