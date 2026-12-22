import { Form, Head } from '@inertiajs/react';
import InviteAcceptanceController from '@/actions/App/Http/Controllers/AccessControl/InviteAcceptanceController';
import { FormField } from '@/components/form-field';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import type { AcceptInviteProps } from '@/types';

export default function AcceptInvite({
    token,
    roleName,
    passwordRules,
}: AcceptInviteProps) {
    return (
        <>
            <Head title="Accept your invite" />

            <Form
                {...InviteAcceptanceController.store.form({ token })}
                resetOnSuccess={['password', 'password_confirmation']}
            >
                {({ processing, errors }) => (
                    <div className="grid gap-6">
                        <p className="text-muted-foreground text-center text-sm">
                            You&apos;ll join with the{' '}
                            <span className="text-foreground font-medium">
                                {roleName}
                            </span>{' '}
                            role.
                        </p>

                        <InputError message={errors.invite} />

                        <FormField name="name" label="Name" error={errors.name}>
                            {(control) => (
                                <Input
                                    {...control}
                                    type="text"
                                    required
                                    autoFocus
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
                                    required
                                    autoComplete="email"
                                    autoCapitalize="none"
                                    spellCheck={false}
                                    placeholder="email@example.com"
                                />
                            )}
                        </FormField>

                        <FormField
                            name="password"
                            label="Password"
                            error={errors.password}
                        >
                            {(control) => (
                                <PasswordInput
                                    {...control}
                                    required
                                    autoComplete="new-password"
                                    placeholder="Password"
                                    passwordrules={passwordRules}
                                />
                            )}
                        </FormField>

                        <FormField
                            name="password_confirmation"
                            label="Confirm password"
                            error={errors.password_confirmation}
                        >
                            {(control) => (
                                <PasswordInput
                                    {...control}
                                    required
                                    autoComplete="new-password"
                                    placeholder="Confirm password"
                                    passwordrules={passwordRules}
                                />
                            )}
                        </FormField>

                        <Button
                            type="submit"
                            className="mt-2 w-full"
                            disabled={processing}
                        >
                            {processing && <Spinner />}
                            {processing
                                ? 'Creating account…'
                                : 'Create account'}
                        </Button>

                        <div className="text-muted-foreground text-center text-sm">
                            Already have an account?{' '}
                            <TextLink href={login()}>Sign in</TextLink>
                        </div>
                    </div>
                )}
            </Form>
        </>
    );
}

AcceptInvite.layout = {
    title: 'Accept your invite',
    description: 'Create your account to get started',
};
