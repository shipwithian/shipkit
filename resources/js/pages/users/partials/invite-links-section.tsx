import { CopyButton } from '@/components/copy-button';
import { Badge } from '@/components/ui/badge';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { dateTime } from '@/lib/date-time';
import { RevokeInviteLinkDialog } from '@/pages/users/partials/revoke-invite-link-dialog';
import type { InviteLinkListItem } from '@/types';

const STATUS_LABELS: Record<string, string> = {
    active: 'Active',
    expired: 'Expired',
    exhausted: 'Used up',
    revoked: 'Revoked',
};

function linkName(inviteLink: InviteLinkListItem): string {
    return inviteLink.label ?? inviteLink.role_name ?? 'invite';
}

export function InviteLinksSection({
    inviteLinks,
}: {
    inviteLinks: InviteLinkListItem[];
}) {
    return (
        <section aria-labelledby="invite-links" className="grid gap-3">
            <div>
                <h2 id="invite-links" className="text-base font-medium">
                    Invite links
                </h2>
                <p className="text-muted-foreground text-sm">
                    Share a link so people can create their own account with a
                    role you chose. You can copy a link only when you hold every
                    permission of its role.
                </p>
            </div>
            <div className="bg-card overflow-hidden rounded-xl border">
                <div className="overflow-x-auto">
                    <Table>
                        <TableHeader className="bg-muted/50">
                            <TableRow>
                                {['Link', 'Sign-ups', 'Status'].map(
                                    (heading) => (
                                        <TableHead
                                            key={heading}
                                            className="px-4 py-3 font-medium"
                                        >
                                            {heading}
                                        </TableHead>
                                    ),
                                )}
                                <TableHead className="px-4 py-3 text-right font-medium">
                                    Actions
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {inviteLinks.map((inviteLink) => (
                                <InviteLinkRow
                                    key={inviteLink.id}
                                    inviteLink={inviteLink}
                                />
                            ))}
                            {inviteLinks.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={4}
                                        className="text-muted-foreground px-4 py-10 text-center"
                                    >
                                        No invite links yet.
                                    </TableCell>
                                </TableRow>
                            )}
                        </TableBody>
                    </Table>
                </div>
            </div>
        </section>
    );
}

function InviteLinkRow({ inviteLink }: { inviteLink: InviteLinkListItem }) {
    const name = linkName(inviteLink);
    const active = inviteLink.status === 'active';

    return (
        <TableRow>
            <TableCell className="px-4 py-3">
                <div className="font-medium">{name}</div>
                <div className="text-muted-foreground">
                    {[
                        inviteLink.label && inviteLink.role_name,
                        inviteLink.creator_name &&
                            `by ${inviteLink.creator_name}`,
                    ]
                        .filter(Boolean)
                        .join(', ')}
                </div>
            </TableCell>
            <TableCell className="px-4 py-3 tabular-nums">
                {inviteLink.max_uses === null
                    ? inviteLink.uses_count
                    : `${inviteLink.uses_count} of ${inviteLink.max_uses}`}
            </TableCell>
            <TableCell className="px-4 py-3">
                <Badge variant={active ? 'default' : 'secondary'}>
                    {STATUS_LABELS[inviteLink.status]}
                </Badge>
                {active && (
                    <div className="text-muted-foreground mt-1 text-xs">
                        {inviteLink.expires_at
                            ? `Until ${dateTime(inviteLink.expires_at)}`
                            : 'Never expires'}
                    </div>
                )}
            </TableCell>
            <TableCell className="px-4 py-3">
                <div className="flex justify-end gap-1">
                    {inviteLink.url && (
                        <CopyButton
                            text={inviteLink.url}
                            label={`${name} link`}
                        />
                    )}
                    {active && inviteLink.can.revoke && (
                        <RevokeInviteLinkDialog
                            id={inviteLink.id}
                            name={name}
                        />
                    )}
                </div>
            </TableCell>
        </TableRow>
    );
}
