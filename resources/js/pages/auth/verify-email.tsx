// Components
import { Form, Head } from '@inertiajs/react';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { forgetAllDrafts } from '@/lib/form-drafts';
import { logout } from '@/routes';
import { send } from '@/routes/verification';
import type { VerifyEmailProps } from '@/types';

export default function VerifyEmail({ status }: VerifyEmailProps) {
    return (
        <>
            <Head title="Email verification" />

            {status === 'verification-link-sent' && (
                <div
                    role="status"
                    className="text-success mb-4 text-center text-sm font-medium"
                >
                    A new verification link has been sent to the email address
                    you provided during registration.
                </div>
            )}

            <Form {...send.form()} className="space-y-6 text-center">
                {({ processing }) => (
                    <>
                        <Button disabled={processing} variant="secondary">
                            {processing && <Spinner />}
                            {processing
                                ? 'Sending…'
                                : 'Resend verification email'}
                        </Button>

                        <TextLink
                            href={logout()}
                            onClick={forgetAllDrafts}
                            className="mx-auto block text-sm"
                        >
                            Log out
                        </TextLink>
                    </>
                )}
            </Form>
        </>
    );
}

VerifyEmail.layout = {
    title: 'Email verification',
    description:
        'Please verify your email address by clicking on the link we just emailed to you.',
};
