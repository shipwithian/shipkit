import { Form, Head } from '@inertiajs/react';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import Heading from '@/components/heading';
import { FormField } from '@/components/form-field';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { UnsavedChanges } from '@/components/unsaved-changes';
import { edit } from '@/routes/security';
import { ManagePasskeys } from '@/pages/settings/partials/manage-passkeys';
import { ManageTwoFactor } from '@/pages/settings/partials/manage-two-factor';
import { PersonalAccessTokens } from '@/pages/settings/partials/personal-access-tokens';
import type { SecurityEditProps } from '@/types';

export default function Security(props: SecurityEditProps) {
    return (
        <>
            <Head title="Security settings" />

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Update password"
                    description="Ensure your account is using a long, random password to stay secure"
                />

                <Form
                    {...SecurityController.update.form()}
                    options={{
                        preserveScroll: true,
                    }}
                    resetOnError={[
                        'password',
                        'password_confirmation',
                        'current_password',
                    ]}
                    resetOnSuccess
                    className="space-y-6"
                >
                    {({ errors, processing, isDirty }) => (
                        <>
                            <UnsavedChanges when={isDirty && !processing} />
                            <FormField
                                name="current_password"
                                label="Current password"
                                error={errors.current_password}
                            >
                                {(control) => (
                                    <PasswordInput
                                        {...control}
                                        autoComplete="current-password"
                                        placeholder="Current password"
                                    />
                                )}
                            </FormField>

                            <FormField
                                name="password"
                                label="New password"
                                error={errors.password}
                            >
                                {(control) => (
                                    <PasswordInput
                                        {...control}
                                        autoComplete="new-password"
                                        placeholder="New password"
                                        passwordrules={props.passwordRules}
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
                                        autoComplete="new-password"
                                        placeholder="Confirm password"
                                        passwordrules={props.passwordRules}
                                    />
                                )}
                            </FormField>

                            <div className="flex items-center gap-4">
                                <Button
                                    disabled={processing || !isDirty}
                                    data-test="update-password-button"
                                >
                                    Save
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>

            <ManageTwoFactor
                canManageTwoFactor={props.canManageTwoFactor}
                requiresConfirmation={props.requiresConfirmation}
                twoFactorEnabled={props.twoFactorEnabled}
            />

            <ManagePasskeys
                canManagePasskeys={props.canManagePasskeys}
                passkeys={props.passkeys}
            />

            <PersonalAccessTokens tokens={props.personalAccessTokens} />
        </>
    );
}

Security.layout = {
    breadcrumbs: [
        {
            title: 'Security settings',
            href: edit(),
        },
    ],
};
