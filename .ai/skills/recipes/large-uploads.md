# Large uploads

A video or another file larger than PHP accepts in one request goes from the browser straight to storage. The browser asks the app for a signed address, sends the file there, and then saves the form with a token that says which file it sent. Files of a few megabytes don't need this: post them with the form, as [Photo uploads](photo-uploads.md) does.

The example stores MP4 videos. In production it needs a bucket, and `league/flysystem-aws-s3-v3` to reach it.

## What the signed address does not protect

It names one path and a time limit, nothing more. Until it expires, whoever holds it can send any file there, of any size and any type, and can send another one over it. So the app never uses the file at that path: it copies the file to a path the browser was never told, and checks the copy.

## Give the browser an address

Files wait in one folder and are kept in another. The disk's name comes from config: `local` in development, which Laravel serves signed uploads for, and the bucket in production, because an app server's own disk is wiped on each deploy.

```php
final readonly class UploadTarget
{
    /**
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public string $url,
        public array $headers,
        public string $token,
    ) {}
}
```

```php
final class VideoUpload
{
    public const int MINUTES = 30;

    public const int MAX_MEGABYTES = 100;

    public const string WAITING = 'video-uploads';

    public const string KEPT = 'videos';

    public function targetFor(User $actor): UploadTarget
    {
        $path = self::WAITING.'/'.Str::uuid().'.mp4';
        $expiresAt = now()->addMinutes(self::MINUTES);

        return new UploadTarget(
            url: Storage::disk(Video::disk())->temporaryUploadUrl($path, $expiresAt)['url'],
            // The bucket stores these with the file. Laravel also returns a Host header, which a
            // browser sets itself and refuses to take from a script.
            headers: [
                'Content-Type' => 'video/mp4',
                'Cache-Control' => 'public, max-age=31536000, immutable',
            ],
            token: Crypt::encryptString(json_encode([
                'path' => $path,
                'user_id' => $actor->getKey(),
                'expires_at' => $expiresAt->getTimestamp(),
            ], JSON_THROW_ON_ERROR)),
        );
    }

    /**
     * Where the file this token stands for is waiting.
     *
     * @throws UploadCannotBeUsed
     */
    public function waitingPath(User $actor, string $token): string
    {
        try {
            $upload = json_decode(Crypt::decryptString($token), true);
        } catch (DecryptException) {
            throw new UploadCannotBeUsed;
        }

        if (
            ! is_array($upload)
            || ! is_string($upload['path'] ?? null)
            || ! str_starts_with($upload['path'], self::WAITING.'/')
            || ($upload['user_id'] ?? null) !== $actor->getKey()
            || ($upload['expires_at'] ?? 0) < now()->getTimestamp()
        ) {
            throw new UploadCannotBeUsed;
        }

        return $upload['path'];
    }

    /**
     * Copy a waiting file to a path of its own, and return that path once the copy is known to be
     * a video. The waiting file stays, so a save that fails can be tried again.
     *
     * @throws UploadDidNotArrive
     * @throws VideoIsTooLarge
     * @throws VideoIsNotMp4
     */
    public function keep(string $waitingPath): string
    {
        $disk = Storage::disk(Video::disk());

        if (! $disk->exists($waitingPath)) {
            throw new UploadDidNotArrive;
        }

        $path = self::KEPT.'/'.Str::uuid().'.mp4';

        if (! $disk->copy($waitingPath, $path)) {
            throw new RuntimeException('The video could not be stored.');
        }

        try {
            $this->ensureIsVideo($disk, $path);
        } catch (Throwable $exception) {
            $disk->delete($path);

            throw $exception;
        }

        return $path;
    }

    private function ensureIsVideo(Filesystem $disk, string $path): void
    {
        if ($disk->size($path) > self::MAX_MEGABYTES * 1024 * 1024) {
            throw new VideoIsTooLarge;
        }

        $stream = $disk->readStream($path);
        $start = $stream === null ? '' : (string) stream_get_contents($stream, 8);

        if ($stream !== null) {
            fclose($stream);
        }

        // Every MP4 starts with a length, then "ftyp". The type is the one the browser sent, and
        // the bucket serves the file with it, so a page posing as a video is refused as well.
        if (substr($start, 4, 4) !== 'ftyp' || $disk->mimeType($path) !== 'video/mp4') {
            throw new VideoIsNotMp4;
        }
    }
}
```

`Filesystem` is `Illuminate\Filesystem\FilesystemAdapter`, which has `mimeType()`; the contract does not. The controller that returns the address authorizes with the policy ability that creates the record, answers 201 with `url`, `headers`, and `token`, and its route is throttled per user.

## Save it

The Form Request takes the token as a string. The Action turns it into a stored file:

```php
public function handle(User $actor, string $title, string $uploadToken): Video
{
    $disk = Storage::disk(Video::disk());
    $waitingPath = $this->upload->waitingPath($actor, $uploadToken);
    $path = $this->upload->keep($waitingPath);

    try {
        $video = new Video(['title' => $title]);
        $video->path = $path;
        $video->save();
    } catch (Throwable $exception) {
        $disk->delete($path);

        throw $exception;
    }

    $disk->delete($waitingPath);

    return $video;
}
```

Deleting the waiting file is what makes a token work once. An update does the same, and deletes the file it replaced last, as the photo recipe does.

## Send it from the browser

`fetch` cannot report how much is sent, so use `XMLHttpRequest`. Save this as `upload-file.ts` in the `lib` folder:

```ts
type Options = {
    headers: Record<string, string>;
    /** How much of the file is sent, from 0 to 100. */
    onProgress: (percentage: number) => void;
    signal: AbortSignal;
};

/**
 * Send a file straight to a signed storage address. Rejects when the file does not arrive or
 * `signal` stops it.
 */
export function uploadFile(
    url: string,
    file: File,
    { headers, onProgress, signal }: Options,
): Promise<void> {
    return new Promise((resolve, reject) => {
        const request = new XMLHttpRequest();
        const fail = () => reject(new Error('The file did not arrive.'));

        request.open('PUT', url);
        Object.entries(headers).forEach(([name, value]) =>
            request.setRequestHeader(name, value),
        );
        request.upload.addEventListener('progress', (event) => {
            if (event.lengthComputable) {
                onProgress((event.loaded / event.total) * 100);
            }
        });
        request.addEventListener('load', () =>
            request.status >= 200 && request.status < 300 ? resolve() : fail(),
        );
        request.addEventListener('error', fail);
        request.addEventListener('abort', fail);
        signal.addEventListener('abort', () => request.abort(), { once: true });

        if (signal.aborted) {
            fail();
        } else {
            request.send(file);
        }
    });
}
```

- Choose the file with `FileDropzone`, whose `maxBytes` refuses a large one before it is sent and whose `progress` shows the percentage.
- Submitting sends the file first, then saves with the token. Keep the token with its `File`, so a save refused for another field does not send the video again. Forget it when the error is about the video.
- Keep the save button disabled from the start of the upload to the end of the save, and abort the upload when the dialog closes.

## Clear away what was never saved

People close the tab halfway, so files are left waiting. Because they have a folder of their own, everything in it older than a day can go, with no need to ask the database. Put this in an Action, called by a command that `routes/console.php` schedules daily beside the other cleanups:

```php
public function handle(): void
{
    $disk = Storage::disk(Video::disk());
    $yesterday = now()->subDay()->getTimestamp();
    $abandoned = [];

    // One listing carries every file's age; asking for each would be a request per file.
    foreach ($disk->getDriver()->listContents(VideoUpload::WAITING) as $file) {
        if ($file->isFile() && ($file->lastModified() ?? PHP_INT_MAX) < $yesterday) {
            $abandoned[] = $file->path();
        }
    }

    $disk->delete($abandoned);
}
```

## Set up storage

- **The bucket's CORS settings** allow `PUT` from the app's domain with the `Content-Type` and `Cache-Control` headers. Without them every upload fails in the browser while the server's tests pass, so ask the user to set them before shipping.
- **In development** the same `PUT` goes through PHP, so `post_max_size` must be larger than the biggest file.
- **Who may watch** decides the address: a public bucket's `url()`, or `temporaryUrl()` from a private one when the policy limits who sees the record.

## Prove

- A real `PUT` to the signed address, then a save, stores the video under `videos/` and leaves nothing waiting. Use a real disk: `Storage::fake()` has no route that receives files.
- Sending another file to the same address after the save does not change the saved video.
- The token is refused after 30 minutes, for another user, when altered, after one save, and before the file arrived.
- A file over the limit, a text file named `.mp4`, and an MP4 sent as `text/html` are refused, and no copy is left. The last one needs the bucket or a mocked disk, because a local disk works the type out from the contents.
- A save that fails deletes the copy, and the same token works on the next try.
- The cleanup deletes a waiting file older than a day, and keeps a newer one and every saved video.
