# Email unsubscribe

For any email someone did not ask for one by one: updates, reminders, digests. Gmail and Yahoo expect a one-click unsubscribe from bulk senders and show it as a button beside the sender's name. Emails a person triggers themselves, such as a password reset, do not need it.

## The trap: three requests, one address

Mail scanners open every link in an email, and the mail app's own button posts without a session. So the same address answers three ways:

| Request  | Sent by                 | Does                                                       |
| -------- | ----------------------- | ---------------------------------------------------------- |
| `GET`    | The link, and scanners  | Asks, and changes nothing                                  |
| `DELETE` | The button on that page | Unsubscribes, then redirects to the `GET`                  |
| `POST`   | The mail app (RFC 8058) | Unsubscribes, exempt from CSRF, answering 200, no redirect |

```php
Route::middleware([KeepLinkPrivate::class, 'throttle:unsubscribe'])
    ->prefix('unsubscribe/{unsubscribeToken}')->name('unsubscribe.')->group(function () {
        Route::get('/', [UnsubscribeController::class, 'show'])->name('show');
        Route::delete('/', [UnsubscribeController::class, 'destroy'])->name('destroy');

        // Sent by the mail app's own button, which has no session. The token is its key.
        Route::post('/', [UnsubscribeController::class, 'fromMailApp'])
            ->withoutMiddleware(PreventRequestForgery::class)
            ->name('from-mail-app');
    });
```

## Tell the mail app

```php
return (new MailMessage)
    ->subject(...)
    ->withSymfonyMessage(function (Email $message) use ($unsubscribeUrl): void {
        $message->getHeaders()
            ->addTextHeader('List-Unsubscribe', "<{$unsubscribeUrl}>")
            ->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
    });
```

Both headers are needed, the address must be HTTPS, and the message must be DKIM-signed over them, which the mail provider does. Put a visible link in the footer as well.

## Keep the subscription

- One row per person and thing they follow, with a unique index over both and a random `unsubscribe_token` of its own. Lowercase the email before saving. Subscribing uses `firstOrCreate()`, so asking twice keeps one row and its token.
- Unsubscribing twice succeeds twice: an unknown token shows the "you are unsubscribed" page, because the person got what they wanted.
- A queued email may leave after someone unsubscribed. Check again in the notification's `shouldSend()`.
- Anyone can type anyone's address into a public sign-up form. When it is open to strangers, email a confirmation link and send nothing else until it is used.
- Put user-written text in the email as plain text: escape it for Markdown as well as HTML, or a name such as `[click](https://evil.test)` becomes a link in your email.

## Prove

- The `GET` leaves the subscription in place.
- The `POST` without a session or CSRF token removes it and answers 200, not a redirect.
- The email carries both headers with the address of its own recipient.
- An unknown or used token shows the same page as success.
- An email queued before unsubscribing is not sent after.
