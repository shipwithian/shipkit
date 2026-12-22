import { Form } from '@inertiajs/react';
import { RefreshCw } from 'lucide-react';
import { useState } from 'react';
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
import { regenerateRecoveryCodes } from '@/routes/two-factor';

type Props = {
    /** Loads the new codes. The dialog covers the old ones, which no longer work, until it is done. */
    onRegenerated: () => Promise<void>;
};

export function RegenerateRecoveryCodesDialog({ onRegenerated }: Props) {
    const [open, setOpen] = useState(false);

    async function showNewCodes(): Promise<void> {
        await onRegenerated();
        setOpen(false);
    }

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button
                    variant="secondary"
                    aria-describedby="regenerate-warning"
                >
                    <RefreshCw aria-hidden="true" /> Regenerate codes
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Regenerate recovery codes?</DialogTitle>
                    <DialogDescription>
                        The codes you have saved stop working right away. Save
                        the new ones in their place.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...regenerateRecoveryCodes.form()}
                    options={{ preserveScroll: true }}
                    onSuccess={() => void showNewCodes()}
                >
                    {({ processing }) => (
                        <DialogFooter>
                            <DialogClose asChild>
                                <Button
                                    type="button"
                                    variant="secondary"
                                    disabled={processing}
                                >
                                    Cancel
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={processing}
                            >
                                {processing
                                    ? 'Regenerating…'
                                    : 'Regenerate codes'}
                            </Button>
                        </DialogFooter>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
