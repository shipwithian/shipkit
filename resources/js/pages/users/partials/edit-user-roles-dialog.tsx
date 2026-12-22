import { useForm } from '@inertiajs/react';
import { UserCog } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import UserRoleController from '@/actions/App/Http/Controllers/AccessControl/UserRoleController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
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
import { UnsavedChanges } from '@/components/unsaved-changes';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import type { AssignableRole, UserRoleListItem } from '@/types';

type Props = {
    user: UserRoleListItem;
    roles: AssignableRole[];
};

export function EditUserRolesDialog({ user, roles }: Props) {
    const [open, setOpen] = useState(false);
    const form = useForm({ roles: [...user.role_ids] });

    function openChange(next: boolean): void {
        if (next) {
            const currentRoles = [...user.role_ids];
            form.setDefaults({ roles: currentRoles });
            form.setData('roles', currentRoles);
            form.clearErrors();
        }

        setOpen(next);
    }

    const unsaved = useUnsavedChanges(openChange);

    function toggleRole(roleId: string, enabled: boolean): void {
        form.setData(
            'roles',
            enabled
                ? [...form.data.roles, roleId]
                : form.data.roles.filter((id) => id !== roleId),
        );
    }

    function submit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        form.submit(UserRoleController.update(user), {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    }

    return (
        <Dialog open={open} onOpenChange={unsaved.onOpenChange}>
            <DialogTrigger asChild>
                <Button
                    variant="outline"
                    size="sm"
                    className="max-sm:size-9"
                    aria-label={`Manage roles for ${user.name}`}
                >
                    <UserCog aria-hidden="true" />
                    <span className="max-sm:sr-only">Roles</span>
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Roles for {user.name}</DialogTitle>
                    <DialogDescription>
                        Choose the roles this user holds.
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4">
                    <UnsavedChanges
                        when={form.isDirty && !form.processing}
                        onChange={unsaved.track}
                    />
                    <div
                        role="group"
                        aria-label="Roles"
                        aria-describedby={
                            form.errors.roles && `user-${user.id}-roles-error`
                        }
                        className="grid gap-3"
                    >
                        {roles.map((role) => (
                            <div
                                key={role.id}
                                className="flex items-center gap-3"
                            >
                                <Checkbox
                                    id={`user-${user.id}-role-${role.id}`}
                                    checked={form.data.roles.includes(role.id)}
                                    onCheckedChange={(value) =>
                                        toggleRole(role.id, value === true)
                                    }
                                />
                                <Label
                                    htmlFor={`user-${user.id}-role-${role.id}`}
                                    className="cursor-pointer"
                                >
                                    {role.name}
                                </Label>
                            </div>
                        ))}
                        {roles.length === 0 && (
                            <p className="text-muted-foreground text-sm">
                                No roles have been created.
                            </p>
                        )}
                        <InputError
                            id={`user-${user.id}-roles-error`}
                            message={form.errors.roles}
                        />
                    </div>
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button
                                type="button"
                                variant="secondary"
                                disabled={form.processing}
                            >
                                Cancel
                            </Button>
                        </DialogClose>
                        <Button disabled={form.processing || !form.isDirty}>
                            {form.processing ? 'Saving…' : 'Save roles'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
