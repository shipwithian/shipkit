import { Head } from '@inertiajs/react';
import { ArrowLeft, Home, RefreshCw } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import { Button } from '@/components/ui/button';
import type { ErrorProps } from '@/types';

const RETRY_STATUSES = new Set([419, 429, 500, 503]);

export default function ErrorsShow({
    status,
    title,
    description,
    home_url,
    app_name: name,
}: ErrorProps) {
    const canRetry = RETRY_STATUSES.has(status);

    return (
        <>
            <Head title={`${status} · ${title}`} />

            <main className="bg-background flex min-h-svh flex-col items-center justify-center gap-6 p-6 md:p-10">
                <div className="flex w-full max-w-md flex-col items-center gap-8 text-center">
                    <a
                        href={home_url}
                        className="flex items-center gap-2 font-medium"
                    >
                        <AppLogoIcon className="size-9 fill-current text-[var(--foreground)] dark:text-white" />
                        <span className="sr-only">{name}</span>
                    </a>

                    <div className="space-y-2">
                        <p className="text-muted-foreground text-sm tabular-nums">
                            {status}
                        </p>
                        <h1 className="text-xl font-medium text-balance">
                            {title}
                        </h1>
                        <p className="text-muted-foreground text-sm text-balance">
                            {description}
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center justify-center gap-3">
                        {canRetry && (
                            <Button
                                type="button"
                                onClick={() => window.location.reload()}
                            >
                                <RefreshCw aria-hidden="true" />
                                Try again
                            </Button>
                        )}

                        <Button
                            variant={canRetry ? 'outline' : 'default'}
                            asChild
                        >
                            <a href={home_url}>
                                <Home aria-hidden="true" />
                                Back to {name}
                            </a>
                        </Button>

                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => window.history.back()}
                        >
                            <ArrowLeft aria-hidden="true" />
                            Go back
                        </Button>
                    </div>
                </div>
            </main>
        </>
    );
}
