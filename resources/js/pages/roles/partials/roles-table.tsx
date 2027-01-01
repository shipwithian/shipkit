import { Link } from '@inertiajs/react';
import { KeyRound } from 'lucide-react';
import RolePermissionController from '@/actions/App/Http/Controllers/AccessControl/RolePermissionController';
import { TableActionsCell, TableActionsHead } from '@/components/table-actions';
import { TableEmptyRow } from '@/components/table-empty-row';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { DeleteRoleDialog } from '@/pages/roles/partials/delete-role-dialog';
import { EditRoleDialog } from '@/pages/roles/partials/edit-role-dialog';
import type { RoleListItem } from '@/types';

type Props = {
    roles: RoleListItem[];
    emptyMessage: string;
    onClearFilters?: () => void;
};

export function RolesTable({ roles, emptyMessage, onClearFilters }: Props) {
    return (
        <div className="bg-card overflow-hidden rounded-xl border">
            <div className="overflow-x-auto">
                <Table>
                    <TableHeader className="bg-muted/50">
                        <TableRow>
                            <TableHead className="px-4 py-3 font-medium">
                                Role
                            </TableHead>
                            <TableHead className="px-4 py-3 font-medium">
                                Permissions
                            </TableHead>
                            <TableHead className="px-4 py-3 font-medium">
                                Users
                            </TableHead>
                            <TableActionsHead />
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {roles.map((role) => (
                            <TableRow key={role.id}>
                                <TableCell className="px-4 py-3 whitespace-normal">
                                    <div className="flex min-w-40 items-center gap-2 font-medium">
                                        <span className="wrap-anywhere">
                                            {role.name}
                                        </span>
                                        {role.is_protected && (
                                            <Badge variant="secondary">
                                                Protected
                                            </Badge>
                                        )}
                                    </div>
                                </TableCell>
                                <TableCell className="text-muted-foreground px-4 py-3 tabular-nums">
                                    {role.permissions_count}
                                </TableCell>
                                <TableCell className="text-muted-foreground px-4 py-3 tabular-nums">
                                    {role.users_count}
                                </TableCell>
                                <TableActionsCell>
                                    {role.can.assignPermissions && (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            className="max-sm:size-9"
                                            asChild
                                        >
                                            <Link
                                                href={RolePermissionController.edit(
                                                    role,
                                                )}
                                                aria-label={`Manage permissions for ${role.name}`}
                                            >
                                                <KeyRound aria-hidden="true" />
                                                <span className="max-sm:sr-only">
                                                    Permissions
                                                </span>
                                            </Link>
                                        </Button>
                                    )}
                                    {role.can.update && !role.is_protected && (
                                        <EditRoleDialog role={role} />
                                    )}
                                    {role.can.delete && !role.is_protected && (
                                        <DeleteRoleDialog role={role} />
                                    )}
                                </TableActionsCell>
                            </TableRow>
                        ))}
                        {roles.length === 0 && (
                            <TableEmptyRow
                                colSpan={4}
                                message={emptyMessage}
                                onClearFilters={onClearFilters}
                            />
                        )}
                    </TableBody>
                </Table>
            </div>
        </div>
    );
}
