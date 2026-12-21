import { Form } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import { useState } from 'react';
import PermissionController from '@/actions/App/Http/Controllers/AccessControl/PermissionController';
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
import type { PermissionListItem } from '@/types';

export function EditPermissionDialog({
    permission,
}: {
    permission: PermissionListItem;
}) {
    const [open, setOpen] = useState(false);
    const unsaved = useUnsavedChanges(setOpen);

    return (
        <Dialog open={open} onOpenChange={unsaved.onOpenChange}>
            <DialogTrigger asChild>
                <Button
                    variant="outline"
                    size="icon"
                    aria-label={`Edit ${permission.name}`}
                >
                    <Pencil />
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Edit permission</DialogTitle>
                    <DialogDescription>
                        Update the permission name.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...PermissionController.update.form(permission)}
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
                                id={`permission-name-${permission.id}`}
                                name="name"
                                label="Name"
                                error={errors.name}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        defaultValue={permission.name}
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
