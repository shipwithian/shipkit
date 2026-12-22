import { FormField } from '@/components/form-field';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { AssignableRole } from '@/types';

type Props = {
    id: string;
    roles: AssignableRole[];
    error?: string;
};

/** Chooses the one role a new person starts with, sent as `role`. */
export function RoleSelect({ id, roles, error }: Props) {
    return (
        <FormField id={id} name="role" label="Role" error={error}>
            {({ name, ...control }) => (
                <Select name={name} required>
                    <SelectTrigger {...control} className="w-full">
                        <SelectValue placeholder="Choose a role" />
                    </SelectTrigger>
                    <SelectContent>
                        {roles.map((role) => (
                            <SelectItem key={role.id} value={role.id}>
                                {role.name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            )}
        </FormField>
    );
}
