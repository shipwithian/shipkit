import { Head } from '@inertiajs/react';
import TextLink from '@/components/text-link';
import { login } from '@/routes';

export default function InviteUnavailable() {
    return (
        <>
            <Head title="Invite link unavailable" />

            <div className="space-y-4 text-center">
                <p className="text-muted-foreground text-sm">
                    This invite link is invalid, expired, or has already reached
                    its limit. Ask whoever sent it for a new link.
                </p>

                <div className="text-muted-foreground text-sm">
                    Already have an account?{' '}
                    <TextLink href={login()}>Sign in</TextLink>
                </div>
            </div>
        </>
    );
}

InviteUnavailable.layout = {
    title: 'Invite link unavailable',
    description: 'This link can no longer be used to create an account',
};
