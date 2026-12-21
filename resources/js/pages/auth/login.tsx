import { Form, Head } from '@inertiajs/react';
import { FormField } from '@/components/form-field';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { register } from '@/routes';
import { store } from '@/routes/login';
import { request } from '@/routes/password';
import PasskeyVerify from '@/components/passkey-verify';
import type { LoginProps } from '@/types';

export default function Login({ status, canResetPassword }: LoginProps) {
    return (
        <>
            <Head title="Log in" />

            <PasskeyVerify />

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-6">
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
                                        autoFocus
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
                                labelAside={
                                    canResetPassword && (
                                        <TextLink
                                            href={request()}
                                            className="text-sm"
                                        >
                                            Forgot your password?
                                        </TextLink>
                                    )
                                }
                            >
                                {(control) => (
                                    <PasswordInput
                                        {...control}
                                        required
                                        autoComplete="current-password"
                                        placeholder="Password"
                                    />
                                )}
                            </FormField>

                            <div className="flex items-center space-x-3">
                                <Checkbox id="remember" name="remember" />
                                <Label htmlFor="remember">Remember me</Label>
                            </div>

                            <Button
                                type="submit"
                                className="mt-4 w-full"
                                disabled={processing}
                                data-test="login-button"
                            >
                                {processing && <Spinner />}
                                {processing ? 'Logging in…' : 'Log in'}
                            </Button>
                        </div>

                        <div className="text-muted-foreground text-center text-sm">
                            Don't have an account?{' '}
                            <TextLink href={register()}>Sign up</TextLink>
                        </div>
                    </>
                )}
            </Form>

            {status && (
                <div
                    role="status"
                    className="text-success mb-4 text-center text-sm font-medium"
                >
                    {status}
                </div>
            )}
        </>
    );
}

Login.layout = {
    title: 'Log in to your account',
    description: 'Enter your email and password below to log in',
};
