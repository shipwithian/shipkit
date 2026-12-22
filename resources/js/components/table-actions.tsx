import type { ReactNode } from 'react';
import { TableCell, TableHead } from '@/components/ui/table';

/**
 * Keeps the column on screen while a table wider than the screen scrolls under it. The gradients
 * lay the header's and the hovered row's tint over the card colour, so nothing shows through.
 */
const PINNED = 'bg-card sticky right-0 px-4 py-3';

/** The heading of a table's last column, which holds each row's buttons. */
export function TableActionsHead() {
    return (
        <TableHead
            className={`${PINNED} from-muted/50 to-muted/50 bg-linear-to-r text-right font-medium`}
        >
            Actions
        </TableHead>
    );
}

/** A row's buttons. On a phone, wrap a button's words in `max-sm:sr-only` when it has an icon. */
export function TableActionsCell({ children }: { children: ReactNode }) {
    return (
        <TableCell
            className={`${PINNED} [tr:hover>&]:from-muted/50 [tr:hover>&]:to-muted/50 [tr:hover>&]:bg-linear-to-r`}
        >
            <div className="flex justify-end gap-2">{children}</div>
        </TableCell>
    );
}
