import { createInertiaApp, router } from '@inertiajs/react';
import type { ComponentType } from 'react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import { focusFirstErrorAfterSubmit } from '@/lib/focus-first-error';
import { forgetDraftsOnSignOut } from '@/lib/form-drafts';
import {
    keepLocalDevPort,
    resolveInertiaBeforeVisit,
} from '@/lib/cross-origin-visit';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    resolve: async (name) => {
        const pages = import.meta.glob<{ default: ComponentType }>([
            './pages/**/*.tsx',
            '!./pages/**/partials/**',
        ]);
        const page = await pages[`./pages/${name}.tsx`]?.();

        if (!page) {
            throw new Error(`Page not found: ${name}`);
        }

        return page.default;
    },
    layout: (name) => {
        switch (true) {
            case name === 'welcome' || name.startsWith('errors/'):
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case ['settings/', 'roles/', 'permissions/', 'users/'].some(
                (prefix) => name.startsWith(prefix),
            ):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: 'var(--foreground)',
    },
});

// This will set light / dark mode on load...
initializeTheme();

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
