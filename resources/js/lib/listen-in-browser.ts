import { router } from '@inertiajs/react';
import {
    keepLocalDevPort,
    resolveInertiaBeforeVisit,
} from '@/lib/cross-origin-visit';
import { focusFirstErrorAfterSubmit } from '@/lib/focus-first-error';
import { forgetDraftsOnSignOut } from '@/lib/form-drafts';

/** Called once by `app.tsx`, in the browser only: what the app listens for on every page. */
export function listenInBrowser(): void {
    focusFirstErrorAfterSubmit();
    forgetDraftsOnSignOut();

    // When PUBLIC_DOMAIN and APP_DOMAIN split the site, a link can cross hosts. Inertia cannot visit
    // another origin, so a cross-origin GET becomes a full-page navigation and its prefetch is
    // dropped. Local *.localhost URLs keep the dev server's port.
    router.on('before', (event) => {
        const action = resolveInertiaBeforeVisit(
            event.detail.visit,
            window.location,
        );

        if (action.type === 'allow') {
            return;
        }

        event.preventDefault();

        if (action.type === 'navigate') {
            window.location.assign(action.url);
        }
    });

    // A plain anchor to a protocol-relative *.localhost URL, as Wayfinder builds for a route on
    // another domain, also keeps the dev server's port.
    document.addEventListener('click', (event) => {
        const port = window.location.port;

        if (
            port === '' ||
            event.defaultPrevented ||
            event.metaKey ||
            event.ctrlKey ||
            event.shiftKey ||
            event.altKey
        ) {
            return;
        }

        const anchor =
            event.target instanceof Element
                ? event.target.closest('a[href]')
                : null;
        const rawHref = anchor?.getAttribute('href');

        if (!rawHref?.startsWith('//')) {
            return;
        }

        const parsed = new URL(`${window.location.protocol}${rawHref}`);

        if (keepLocalDevPort(parsed, port)) {
            event.preventDefault();
            window.location.assign(parsed.toString());
        }
    });
}
