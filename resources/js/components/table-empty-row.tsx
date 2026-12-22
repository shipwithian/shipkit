import { Button } from '@/components/ui/button';
import { TableCell, TableRow } from '@/components/ui/table';

type Props = {
    colSpan: number;
    message: string;
    /** Set while filters hide every row, so they can be cleared from where the rows would be. */
    onClearFilters?: () => void;
};

/** The row a list table shows in place of its records when there are none. */
export function TableEmptyRow({ colSpan, message, onClearFilters }: Props) {
    return (
        <TableRow>
            <TableCell
                colSpan={colSpan}
                className="text-muted-foreground px-4 py-10 text-center"
            >
                <p>{message}</p>
                {onClearFilters && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="mt-3"
                        onClick={onClearFilters}
                    >
                        Clear filters
                    </Button>
                )}
            </TableCell>
        </TableRow>
    );
}
