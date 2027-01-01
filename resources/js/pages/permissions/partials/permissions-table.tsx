import { TableActionsCell, TableActionsHead } from '@/components/table-actions';
import { TableEmptyRow } from '@/components/table-empty-row';
import { Badge } from '@/components/ui/badge';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { DeletePermissionDialog } from '@/pages/permissions/partials/delete-permission-dialog';
import { EditPermissionDialog } from '@/pages/permissions/partials/edit-permission-dialog';
import type { PermissionListItem } from '@/types';

export function PermissionsTable({
    permissions,
    emptyMessage,
    onClearFilters,
}: {
    permissions: PermissionListItem[];
    emptyMessage: string;
    onClearFilters?: () => void;
}) {
    return (
        <div className="bg-card overflow-hidden rounded-xl border">
            <div className="overflow-x-auto">
                <Table>
                    <TableHeader className="bg-muted/50">
                        <TableRow>
                            <TableHead className="px-4 py-3 font-medium">
                                Permission
                            </TableHead>
                            <TableHead className="px-4 py-3 font-medium">
                                Roles
                            </TableHead>
                            <TableHead className="px-4 py-3 font-medium">
                                Direct users
                            </TableHead>
                            <TableActionsHead />
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {permissions.map((permission) => (
                            <TableRow key={permission.id}>
                                <TableCell className="px-4 py-3 whitespace-normal">
                                    <div className="flex min-w-40 items-center gap-2 font-medium">
                                        <span className="wrap-anywhere">
                                            {permission.name}
                                        </span>
                                        {permission.is_protected && (
                                            <Badge variant="secondary">
                                                Protected
                                            </Badge>
                                        )}
                                    </div>
                                </TableCell>
                                <TableCell className="text-muted-foreground px-4 py-3 tabular-nums">
                                    {permission.roles_count}
                                </TableCell>
                                <TableCell className="text-muted-foreground px-4 py-3 tabular-nums">
                                    {permission.users_count}
                                </TableCell>
                                <TableActionsCell>
                                    {permission.can.update &&
                                        !permission.is_protected && (
                                            <EditPermissionDialog
                                                permission={permission}
                                            />
                                        )}
                                    {permission.can.delete &&
                                        !permission.is_protected && (
                                            <DeletePermissionDialog
                                                permission={permission}
                                            />
                                        )}
                                </TableActionsCell>
                            </TableRow>
                        ))}
                        {permissions.length === 0 && (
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
