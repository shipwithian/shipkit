import { Form } from '@inertiajs/react';
import { Ban } from 'lucide-react';
import { useState } from 'react';
import InviteLinkController from '@/actions/App/Http/Controllers/AccessControl/InviteLinkController';
import AlertError from '@/components/alert-error';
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

type Props = {
    id: string;
    name: string;
};

export function RevokeInviteLinkDialog({ id, name }: Props) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    title={`Revoke ${name} link`}
                    aria-label={`Revoke ${name} link`}
                >
                    <Ban aria-hidden="true" />
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        Revoke the &ldquo;{name}&rdquo; link?
                    </DialogTitle>
                    <DialogDescription>
                        It stops working at once and cannot be turned back on.
                        People who already signed up keep their accounts.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...InviteLinkController.destroy.form(id)}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    className="space-y-4"
                >
                    {({ errors, processing }) => (
                        <>
                            {errors.invite && (
                                <AlertError errors={[errors.invite]} />
                            )}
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
                                    variant="destructive"
                                    disabled={processing}
                                >
                                    {processing ? 'Revoking…' : 'Revoke link'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
