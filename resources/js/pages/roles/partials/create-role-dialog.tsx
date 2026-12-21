import { Form } from '@inertiajs/react';
import { Plus } from 'lucide-react';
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

export function CreateRoleDialog() {
    const [creating, setCreating] = useState(false);
    const unsaved = useUnsavedChanges(setCreating);

    return (
        <Dialog open={creating} onOpenChange={unsaved.onOpenChange}>
            <DialogTrigger asChild>
                <Button>
                    <Plus />
                    New role
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Create role</DialogTitle>
                    <DialogDescription>
                        Add a role, then assign its permissions from the roles
                        table.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...RoleController.store.form()}
                    onSuccess={() => setCreating(false)}
                    resetOnSuccess
                    className="space-y-4"
                >
                    {({ errors, processing, isDirty }) => (
                        <>
                            <UnsavedChanges
                                when={isDirty && !processing}
                                onChange={unsaved.track}
                            />
                            <FormField
                                id="new-role-name"
                                name="name"
                                label="Name"
                                error={errors.name}
                            >
                                {(control) => (
                                    <Input {...control} autoFocus required />
                                )}
                            </FormField>
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button disabled={processing || !isDirty}>
                                    Create role
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
