import { Form } from '@inertiajs/react';
import { Link2 } from 'lucide-react';
import { useState } from 'react';
import InviteLinkController from '@/actions/App/Http/Controllers/AccessControl/InviteLinkController';
import { FormDialogBody, FormDialogContent } from '@/components/form-dialog';
import { FormField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Dialog, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { UnsavedChanges } from '@/components/unsaved-changes';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { RoleSelect } from '@/pages/users/partials/role-select';
import type { AssignableRole } from '@/types';

const NEVER = 'never';

const LIFETIMES = [
    { value: '1', label: '1 day' },
    { value: '7', label: '7 days' },
    { value: '30', label: '30 days' },
    { value: NEVER, label: 'Never expires' },
];

export function CreateInviteLinkDialog({ roles }: { roles: AssignableRole[] }) {
    const [open, setOpen] = useState(false);
    const unsaved = useUnsavedChanges(setOpen);

    return (
        <Dialog open={open} onOpenChange={unsaved.onOpenChange}>
            <DialogTrigger asChild>
                <Button variant="outline">
                    <Link2 aria-hidden="true" />
                    Create invite link
                </Button>
            </DialogTrigger>
            <FormDialogContent
                title="Create invite link"
                description="Anyone who opens the link can create an account with the role you choose."
            >
                <Form
                    {...InviteLinkController.store.form()}
                    transform={(data) => ({
                        ...data,
                        expires_in_days:
                            data.expires_in_days === NEVER
                                ? null
                                : data.expires_in_days,
                    })}
                    onSuccess={() => setOpen(false)}
                >
                    {({ errors, processing, isDirty }) => (
                        <FormDialogBody
                            submitLabel={
                                processing ? 'Creating…' : 'Create link'
                            }
                            canSubmit={!processing && isDirty}
                        >
                            <UnsavedChanges
                                when={isDirty && !processing}
                                onChange={unsaved.track}
                            />
                            <RoleSelect
                                id="invite-role"
                                roles={roles}
                                error={errors.role ?? errors.roles}
                            />
                            <FormField
                                id="invite-label"
                                name="label"
                                label="Label"
                                optional
                                error={errors.label}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        maxLength={100}
                                        placeholder="Kitchen staff"
                                        autoComplete="off"
                                    />
                                )}
                            </FormField>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <FormField
                                    id="invite-expires"
                                    name="expires_in_days"
                                    label="Expires in"
                                    error={errors.expires_in_days}
                                >
                                    {({ name, ...control }) => (
                                        <Select name={name} defaultValue="7">
                                            <SelectTrigger
                                                {...control}
                                                className="w-full"
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {LIFETIMES.map((lifetime) => (
                                                    <SelectItem
                                                        key={lifetime.value}
                                                        value={lifetime.value}
                                                    >
                                                        {lifetime.label}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    )}
                                </FormField>
                                <FormField
                                    id="invite-max-uses"
                                    name="max_uses"
                                    label="Sign-up limit"
                                    optional
                                    error={errors.max_uses}
                                >
                                    {(control) => (
                                        <Input
                                            {...control}
                                            type="number"
                                            min={1}
                                            max={1000}
                                            placeholder="No limit"
                                        />
                                    )}
                                </FormField>
                            </div>
                        </FormDialogBody>
                    )}
                </Form>
            </FormDialogContent>
        </Dialog>
    );
}
