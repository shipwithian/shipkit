import { Form, Head } from '@inertiajs/react';
import { Link } from '@inertiajs/react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import { DeleteUser } from '@/pages/settings/partials/delete-user';
import Heading from '@/components/heading';
import { FormField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { UnsavedChanges } from '@/components/unsaved-changes';
import { useAuthUser } from '@/hooks/use-auth-user';
import { edit } from '@/routes/profile';
import type { ProfileEditProps } from '@/types';
import { send } from '@/routes/verification';

export default function Profile({ mustVerifyEmail, status }: ProfileEditProps) {
    const user = useAuthUser();

    return (
        <>
            <Head title="Profile settings" />

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Profile"
                    description="Update your name and email address"
                />

                <Form
                    {...ProfileController.update.form()}
                    options={{
                        preserveScroll: true,
                    }}
                    setDefaultsOnSuccess
                    className="space-y-6"
                >
                    {({ processing, errors, isDirty }) => (
                        <>
                            <UnsavedChanges when={isDirty && !processing} />
                            <FormField
                                name="name"
                                label="Name"
                                error={errors.name}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        defaultValue={user.name}
                                        required
                                        autoComplete="name"
                                        placeholder="Full name"
                                    />
                                )}
                            </FormField>

                            <FormField
                                name="email"
                                label="Email address"
                                error={errors.email}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        type="email"
                                        autoCapitalize="none"
                                        spellCheck={false}
                                        defaultValue={user.email}
                                        required
                                        autoComplete="username"
                                        placeholder="Email address"
                                    />
                                )}
                            </FormField>

                            {mustVerifyEmail &&
                                user.email_verified_at === null && (
                                    <div>
                                        <p className="text-muted-foreground -mt-4 text-sm">
                                            Your email address is unverified.{' '}
                                            <Link
                                                href={send()}
                                                as="button"
                                                className="text-foreground underline underline-offset-4 transition-colors duration-300 ease-out"
                                            >
                                                Click here to re-send the
                                                verification email.
                                            </Link>
                                        </p>

                                        {status ===
                                            'verification-link-sent' && (
                                            <div
                                                role="status"
                                                className="text-success mt-2 text-sm font-medium"
                                            >
                                                A new verification link has been
                                                sent to your email address.
                                            </div>
                                        )}
                                    </div>
                                )}

                            <div className="flex items-center gap-4">
                                <Button
                                    disabled={processing || !isDirty}
                                    data-test="update-profile-button"
                                >
                                    Save
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>

            {!user.is_protected && <DeleteUser />}
        </>
    );
}

Profile.layout = {
    breadcrumbs: [
        {
            title: 'Profile settings',
            href: edit(),
        },
    ],
};
