<?php

namespace App\Http\Props;

use App\Support\AppDomains;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props for `errors/show`, the page a web visitor sees for an HTTP error, and the data of
 * `errors.fallback`, the plain view used when the page itself cannot render. The page carries the
 * app's name itself, because an unmatched URL never runs the middleware that shares it.
 */
#[TypeScript]
final readonly class ErrorProps extends PageProps
{
    public function __construct(
        public int $status,
        public string $title,
        public string $description,
        public string $home_url,
        public string $app_name,
        public bool $can_retry,
    ) {}

    public static function forStatus(int $status): self
    {
        [$title, $description] = match ($status) {
            401 => [__('Sign in to continue'), __('You need to sign in before you can open this page.')],
            403 => [__('You don\'t have access to this page'), __('Your account isn\'t allowed to open this page. If you think it should be, ask an administrator.')],
            404 => [__('Page not found'), __('This page doesn\'t exist, or it has moved.')],
            419 => [__('Your session expired'), __('Pages time out after a while to keep your account safe. Refresh and try again.')],
            429 => [__('Too many requests'), __('That was a lot of requests at once. Wait a moment, then try again.')],
            503 => [__('Back in a moment'), __('We\'re making an update. Refresh in a minute.')],
            default => [__('Something went wrong'), __('The error is on our side, not yours. Refresh and try again.')],
        };

        return new self(
            status: $status,
            title: $title,
            description: $description,
            home_url: AppDomains::publicUrl('/'),
            app_name: (string) config('app.name'),
            can_retry: in_array($status, [419, 429, 500, 503], true),
        );
    }

    /**
     * @return array{status: int, title: string, description: string, home_url: string, app_name: string, can_retry: bool}
     */
    public function toViewData(): array
    {
        return [
            'status' => $this->status,
            'title' => $this->title,
            'description' => $this->description,
            'home_url' => $this->home_url,
            'app_name' => $this->app_name,
            'can_retry' => $this->can_retry,
        ];
    }
}
