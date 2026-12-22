import { Form } from '@inertiajs/react';
import { UserPlus } from 'lucide-react';
import { useState } from 'react';
import UserController from '@/actions/App/Http/Controllers/AccessControl/UserController';
import { FormDialogBody, FormDialogContent } from '@/components/form-dialog';
import { FormField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Dialog, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { UnsavedChanges } from '@/components/unsaved-changes';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { RoleSelect } from '@/pages/users/partials/role-select';
import type { AssignableRole } from '@/types';

export function CreateUserDialog({ roles }: { roles: AssignableRole[] }) {
    const [open, setOpen] = useState(false);
    const unsaved = useUnsavedChanges(setOpen);

    return (
        <Dialog open={open} onOpenChange={unsaved.onOpenChange}>
            <DialogTrigger asChild>
                <Button>
                    <UserPlus aria-hidden="true" />
                    Add member
                </Button>
            </DialogTrigger>
            <FormDialogContent
                title="Add member"
                description="They get an email with a link to set their own password."
            >
                <Form
                    {...UserController.store.form()}
                    onSuccess={() => setOpen(false)}
                >
                    {({ errors, processing, isDirty }) => (
                        <FormDialogBody
                            submitLabel={processing ? 'Adding…' : 'Add member'}
                            canSubmit={!processing && isDirty}
                        >
                            <UnsavedChanges
                                when={isDirty && !processing}
                                onChange={unsaved.track}
                            />
                            <FormField
                                id="member-name"
                                name="name"
                                label="Name"
                                error={errors.name}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        autoComplete="off"
                                        autoFocus
                                        required
                                    />
                                )}
                            </FormField>
                            <FormField
                                id="member-email"
                                name="email"
                                label="Email"
                                error={errors.email}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        type="email"
                                        autoComplete="off"
                                        autoCapitalize="none"
                                        spellCheck={false}
                                        required
                                    />
                                )}
                            </FormField>
                            <RoleSelect
                                id="member-role"
                                roles={roles}
                                error={errors.role ?? errors.roles}
                            />
                        </FormDialogBody>
                    )}
                </Form>
            </FormDialogContent>
        </Dialog>
    );
}
