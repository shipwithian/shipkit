# Photo uploads

A photo is shrunk in the browser, checked and re-encoded on the server, and stored under a name of its own. An AI client, which cannot send a file through a tool call, gets a short-lived link to post it to.

Laravel's own image API (`$request->image()`, `Illuminate\Image\Image`) does the work and needs `intervention/image` 4 installed, plus the GD or Imagick extension. Choose the photo with the `FileDropzone` component.

## Shrink it in the browser

Phone photos are 5 to 12 MB, over many servers' upload limits, so shrink before sending. Save this as `shrink-photo.ts` in the `lib` folder:

```ts
/** The photo types the server can read. */
export const PHOTO_TYPES = 'image/jpeg,image/png,image/webp';

/** Plenty for a 640px card photo, and far below the server's limits. */
const MAX_SIDE = 1600;

/**
 * A copy of a photo small enough to upload quickly, turned the right way up. A photo that is
 * already small is returned as it is. Throws when the browser cannot read the file.
 */
export async function shrinkPhoto(file: File): Promise<File> {
    const bitmap = await createImageBitmap(file, {
        imageOrientation: 'from-image',
    });

    try {
        const scale = MAX_SIDE / Math.max(bitmap.width, bitmap.height);

        if (scale >= 1) {
            return file;
        }

        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);

        const context = canvas.getContext('2d');

        if (!context) {
            throw new Error('This browser cannot draw the photo.');
        }

        // JPEG has no transparency, and would turn it black.
        context.fillStyle = '#fff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);

        const blob = await new Promise<Blob | null>((resolve) => {
            canvas.toBlob(resolve, 'image/jpeg', 0.9);
        });

        if (!blob) {
            throw new Error('This browser cannot save the photo.');
        }

        return new File([blob], 'photo.jpg', { type: 'image/jpeg' });
    } finally {
        bitmap.close();
    }
}
```

## Check it

The server decodes the whole photo into memory, so limit its width and height as well as its size. SVG can carry scripts, and GD cannot read HEIC, so neither passes.

```php
'photo' => [
    'bail',
    'required',
    File::types(['jpg', 'jpeg', 'png', 'webp'])->max(8 * 1024),
    Rule::dimensions()->minWidth(200)->minHeight(200)->maxWidth(4096)->maxHeight(4096),
],
```

Give `photo.uploaded` its own message: it is what a file over PHP's `upload_max_filesize` fails with. Let the Form Request hand the controller the image with `$this->image('photo')`.

## Store it

Re-encoding drops the camera's metadata, such as where the photo was taken. `orient()` comes first, because the rotation is part of that metadata.

```php
public function handle(User $actor, User $member, Image $photo, Channel $channel): void
{
    $disk = Storage::disk(User::photoDisk());
    $path = $this->store($photo);

    try {
        $previous = DB::transaction(function () use ($member, $path): ?string {
            $current = User::query()->whereKey($member->getKey())->lockForUpdate()->firstOrFail();
            $previous = $current->photo_path;
            $current->photo_path = $path;
            $current->save();

            return $previous;
        });
    } catch (Throwable $exception) {
        $disk->delete($path);

        throw $exception;
    }

    if ($previous !== null) {
        $disk->delete($previous);
    }
}

private function store(Image $photo): string
{
    try {
        $path = $photo->orient()->cover(640, 640)->toWebp()->quality(80)
            ->store('photos', User::photoDisk(), ['CacheControl' => 'public, max-age=31536000, immutable']);
    } catch (ImageException) {
        throw new PhotoCannotBeRead;
    }

    return $path !== false ? $path : throw new RuntimeException('The photo could not be stored.');
}
```

The new file is stored first and the old one deleted last, so a failure never leaves a record pointing at a missing photo. Each file has a new name, so browsers may cache it for good. Read the disk's name from config: `public` locally, a public bucket in production, because an app server's own disk is wiped on each deploy.

## Let an AI client send one

A tool returns a signed link, `URL::temporarySignedRoute(...)`, that lasts 15 minutes and names the member. A `GET` shows an upload page and a `POST` takes the file, both behind the `signed` middleware, a per-address throttle, and `App\Http\Middleware\KeepLinkPrivate`.

- **It works once.** Mark the signature used with `Cache::add()` before the upload starts, so only one request can win, and forget the mark if the upload fails, so the person can try again.
- **It dies with the photo it was made for.** Sign a short hash of the current photo's path into the link, and refuse the link when the photo has changed since.
- **It checks the policy again.** Call `Gate::forUser($member)->authorize(...)` on both requests: the member may have lost access since the link was made.
- **It is exempt from the CSRF check**, with `->withoutMiddleware(PreventRequestForgery::class)` on the `POST` route only. The signature is the proof.
- Answer JSON when `$request->expectsJson()`, and redirect a browser to a page that says it worked.

## Prove

- A sideways phone photo is stored upright, square, as WebP, without its metadata.
- Replacing a photo deletes the old file; a failed save deletes the new one.
- A renamed text file, an SVG, a tiny image, and a 10,000-pixel image are each refused with a message a person can act on.
- The link is refused after 15 minutes, after one use, during another upload, for another member, after the photo changed, and after the member lost access.
- The link still works after an upload that was refused or failed.
