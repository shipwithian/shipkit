import { Form } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import { useState } from 'react';
import RoleController from '@/actions/App/Http/Controllers/AccessControl/RoleController';
import { FormField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { UnsavedChanges } from '@/components/unsaved-changes';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import type { RoleListItem } from '@/types';

export function EditRoleDialog({ role }: { role: RoleListItem }) {
    const [open, setOpen] = useState(false);
    const unsaved = useUnsavedChanges(setOpen);

    return (
        <Dialog open={open} onOpenChange={unsaved.onOpenChange}>
            <DialogTrigger asChild>
                <Button
                    variant="outline"
                    size="icon"
                    aria-label={`Edit ${role.name}`}
                >
                    <Pencil />
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Edit role</DialogTitle>
                    <DialogDescription>Update the role name.</DialogDescription>
                </DialogHeader>
                <Form
                    {...RoleController.update.form(role)}
                    onSuccess={() => setOpen(false)}
                    className="space-y-4"
                >
                    {({ errors, processing, isDirty }) => (
                        <>
                            <UnsavedChanges
                                when={isDirty && !processing}
                                onChange={unsaved.track}
                            />
                            <FormField
                                id={`role-name-${role.id}`}
                                name="name"
                                label="Name"
                                error={errors.name}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        defaultValue={role.name}
                                        autoFocus
                                        required
                                    />
                                )}
                            </FormField>
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button disabled={processing || !isDirty}>
                                    Save changes
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
