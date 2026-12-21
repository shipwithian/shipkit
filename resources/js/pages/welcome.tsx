import { Head, usePage } from '@inertiajs/react';
import { SkipLink } from '@/components/skip-link';
import { CallToAction } from '@/pages/welcome/partials/call-to-action';
import { FeatureGrid } from '@/pages/welcome/partials/feature-grid';
import { Hero } from '@/pages/welcome/partials/hero';
import { SiteFooter } from '@/pages/welcome/partials/site-footer';
import { SiteHeader } from '@/pages/welcome/partials/site-header';

export default function Welcome() {
    const { auth, name } = usePage().props;
    const isAuthenticated = Boolean(auth.user);

    return (
        <>
            <Head title="Welcome" />

            <div className="bg-background text-foreground flex min-h-svh flex-col">
                <SkipLink />
                <SiteHeader name={name} isAuthenticated={isAuthenticated} />
                <main
                    id="main-content"
                    tabIndex={-1}
                    className="flex-1 focus:outline-none"
                >
                    <Hero isAuthenticated={isAuthenticated} />
                    <FeatureGrid />
                    <CallToAction isAuthenticated={isAuthenticated} />
                </main>
                <SiteFooter name={name} />
            </div>
        </>
    );
}
