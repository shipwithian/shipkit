import { Form, router } from '@inertiajs/react';
import { KeySquare } from 'lucide-react';
import { useEffect, useState } from 'react';
import PersonalAccessTokenController from '@/actions/App/Http/Controllers/Settings/PersonalAccessTokenController';
import { CopyButton } from '@/components/copy-button';
import Heading from '@/components/heading';
import { FormField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { UnsavedChanges } from '@/components/unsaved-changes';
import { relativeTime } from '@/lib/relative-time';
import { RevokeRow } from '@/pages/settings/partials/revoke-row';
import type { PersonalAccessTokenListItem } from '@/types';

type NewToken = { name: string; secret: string };

/**
 * The secret of a token created on this page, which the server sends once as flash data.
 */
function useNewToken(): [NewToken | null, () => void] {
    const [newToken, setNewToken] = useState<NewToken | null>(null);

    useEffect(() => {
        return router.on('flash', (event) => {
            const flash = (event as CustomEvent).detail?.flash;
            const token = flash?.personalAccessToken as NewToken | undefined;

            if (token) {
                setNewToken(token);
            }
        });
    }, []);

    return [newToken, () => setNewToken(null)];
}

export function PersonalAccessTokens({
    tokens,
}: {
    tokens: PersonalAccessTokenListItem[];
}) {
    const [newToken, dismissNewToken] = useNewToken();

    return (
        <div className="space-y-6">
            <Heading
                variant="small"
                title="Personal access tokens"
                description="Tokens let your scripts and tools use the API as you"
            />

            {newToken && (
                <div
                    role="status"
                    className="space-y-3 rounded-lg border p-4"
                    data-test="new-token-secret"
                >
                    <p className="text-sm font-medium">
                        Copy your new token for {newToken.name} now. You won't
                        see it again.
                    </p>
                    <code className="bg-muted block overflow-x-auto rounded p-2 text-xs break-all">
                        {newToken.secret}
                    </code>
                    <div className="flex flex-wrap items-center gap-2">
                        <CopyButton text={newToken.secret} />
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={dismissNewToken}
                        >
                            Done
                        </Button>
                    </div>
                </div>
            )}

            <Form
                {...PersonalAccessTokenController.store.form()}
                options={{ preserveScroll: true }}
                resetOnSuccess
                className="flex flex-col gap-3 sm:flex-row sm:items-start"
            >
                {({ errors, processing, isDirty }) => (
                    <>
                        <UnsavedChanges when={isDirty && !processing} />
                        <FormField
                            id="token_name"
                            name="name"
                            label="Token name"
                            error={errors.name}
                            className="flex-1"
                        >
                            {(control) => (
                                <Input
                                    {...control}
                                    placeholder="Deploy script"
                                />
                            )}
                        </FormField>
                        <Button
                            disabled={processing || !isDirty}
                            className="sm:mt-6"
                        >
                            {processing ? 'Creating…' : 'Create token'}
                        </Button>
                    </>
                )}
            </Form>

            {tokens.length > 0 ? (
                <div className="border-border overflow-hidden rounded-lg border">
                    {tokens.map((token) => (
                        <RevokeRow
                            key={token.id}
                            icon={KeySquare}
                            title={token.name ?? 'Unnamed token'}
                            details={[
                                token.created_at &&
                                    `Created ${relativeTime(token.created_at)}`,
                                token.last_used_at &&
                                    `Last used ${relativeTime(token.last_used_at)}`,
                                token.expires_at &&
                                    `Expires ${relativeTime(token.expires_at)}`,
                            ]}
                            confirmTitle="Revoke this token?"
                            confirmDescription="Scripts using it will stop working immediately."
                            actionLabel="Revoke"
                            url={PersonalAccessTokenController.destroy.url(
                                token.id,
                            )}
                        />
                    ))}
                </div>
            ) : (
                <p className="text-muted-foreground text-sm">
                    No personal access tokens yet.
                </p>
            )}
        </div>
    );
}
