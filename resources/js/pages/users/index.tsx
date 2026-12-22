import { Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import { ListFilter } from '@/components/list-filter';
import { ListPagination } from '@/components/list-pagination';
import { ListToolbar } from '@/components/list-toolbar';
import { useListFilters } from '@/hooks/use-list-filters';
import { CreateInviteLinkDialog } from '@/pages/users/partials/create-invite-link-dialog';
import { CreateUserDialog } from '@/pages/users/partials/create-user-dialog';
import { InviteLinksSection } from '@/pages/users/partials/invite-links-section';
import { UsersTable } from '@/pages/users/partials/users-table';
import { index } from '@/routes/users';
import type { UserRoleIndexProps } from '@/types';

export default function UsersIndex({
    users,
    pagination,
    roles,
    filters,
    inviteLinks,
    can,
}: UserRoleIndexProps) {
    const { apply } = useListFilters(filters);
    const filtered = filters.search !== null || filters.role !== null;

    return (
        <>
            <Head title="Users" />

            <div className="flex flex-col gap-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-start">
                    <Heading
                        title="Users"
                        description="Everyone who can sign in, and the roles they hold."
                    />
                    <div className="flex flex-wrap items-center gap-2">
                        {can.createInvites && (
                            <CreateInviteLinkDialog roles={roles} />
                        )}
                        {can.create && <CreateUserDialog roles={roles} />}
                    </div>
                </div>

                <ListToolbar
                    search={filters.search}
                    onSearch={(search) => apply({ search })}
                    placeholder="Search by name or email"
                >
                    <ListFilter
                        value={filters.role}
                        onChange={(role) => apply({ role })}
                        allLabel="All roles"
                        options={roles.map((role) => ({
                            value: role.id,
                            label: role.name,
                        }))}
                    />
                </ListToolbar>

                <UsersTable
                    users={users}
                    roles={roles}
                    canAssignRoles={can.assignRoles}
                    emptyMessage={
                        filtered
                            ? 'No users match these filters.'
                            : 'No users found.'
                    }
                    onClearFilters={
                        filtered
                            ? () => apply({ search: null, role: null })
                            : undefined
                    }
                />
                <ListPagination pagination={pagination} noun="users" />

                {can.viewInvites && (
                    <InviteLinksSection inviteLinks={inviteLinks} />
                )}
            </div>
        </>
    );
}

UsersIndex.layout = {
    breadcrumbs: [
        {
            title: 'Users',
            href: index(),
        },
    ],
};
