import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

type FormDialogContentProps = {
    title: string;
    description: string;
    /** The form, with `FormDialogBody` as its content. */
    children: ReactNode;
};

/** The frame of a dialog whose form may be taller than the screen: its heading stays in view. */
export function FormDialogContent({
    title,
    description,
    children,
}: FormDialogContentProps) {
    return (
        <DialogContent className="flex max-h-[90svh] flex-col gap-0 p-0 [&>form]:flex [&>form]:min-h-0 [&>form]:flex-1 [&>form]:flex-col">
            <DialogHeader className="border-b p-6">
                <DialogTitle>{title}</DialogTitle>
                <DialogDescription>{description}</DialogDescription>
            </DialogHeader>
            {children}
        </DialogContent>
    );
}

type FormDialogBodyProps = {
    submitLabel: string;
    canSubmit: boolean;
    children: ReactNode;
};

/** The fields, which scroll, above Cancel and the submit button, which do not. */
export function FormDialogBody({
    submitLabel,
    canSubmit,
    children,
}: FormDialogBodyProps) {
    return (
        <>
            <div className="grid min-h-0 flex-1 gap-4 overflow-y-auto p-6">
                {children}
            </div>
            <DialogFooter className="border-t p-6">
                <DialogClose asChild>
                    <Button type="button" variant="secondary">
                        Cancel
                    </Button>
                </DialogClose>
                <Button disabled={!canSubmit}>{submitLabel}</Button>
            </DialogFooter>
        </>
    );
}
