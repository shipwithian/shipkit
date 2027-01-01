---
paths:
    - 'app/Http/Requests/**'
---

# Requests

## Keep Form Requests validation-only

Form Requests own validation and normalization only. Do not add actor authorization methods; controllers invoke the applicable policy explicitly.

## Group requests by feature

Place Form Requests in `app/Http/Requests/{Feature}/`, named exactly after a feature folder in `app/Actions` or `app/Queries`, or `app/Http/Requests/Api/V{n}/` for the versioned API. Only a request every feature shares, such as `ListRequest`, sits directly in `app/Http/Requests/`.

## Never let input decide ownership

Request input must not decide a trusted ownership field, such as a foreign key, when the authenticated actor determines ownership. The controller passes the actor, and the Action sets the owner from it.

## Validate every upload's type and size

A Form Request checks a file's type and size with Laravel's `File` rule, such as `File::types(['png', 'jpg'])->max(2 * 1024)`, using the same limits the page's `FileDropzone` states. Give the size in kilobytes: the string `'2mb'` means 2,000 KB, so a file just under the page's 2 MB would pass there and fail here. The browser's check only saves the user a wasted upload; anyone can skip it.
