import { usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { UnsavedChanges } from '@/components/unsaved-changes';
import type { DraftValues } from '@/lib/form-drafts';
import {
    draftKey,
    fillFields,
    forgetDraft,
    forgetDraftOnceSaved,
    readDraft,
    readFields,
    writeDraft,
} from '@/lib/form-drafts';
import { cn } from '@/lib/utils';

type Props = {
    /** Names the form, and the record when it edits one: "new-order", `order-${order.id}`. */
    name: string;
    /** Whether the form has changes that are not being saved: `isDirty && !processing`. */
    when: boolean;
    /** In a dialog, `track` from `useUnsavedChanges`. */
    onChange?: (hasChanges: boolean) => void;
    className?: string;
};

/**
 * Inside a long form, keeps what was typed in this browser for seven days, so a refresh, a closed
 * tab, or a closed dialog loses nothing. Saving the form, Start over, and signing out clear it. It
 * takes the place of `UnsavedChanges`, and asks as that does when the browser cannot store a draft.
 */
export function FormDraft({ name, when, onChange, className }: Props) {
    const { user } = usePage().props.auth;
    const key = draftKey(name, user?.id);
    const root = useRef<HTMLDivElement>(null);
    const original = useRef<DraftValues>({});
    const filling = useRef(false);
    const [stored, setStored] = useState(false);

    useEffect(() => {
        const form = root.current?.closest('form');

        if (!form) {
            return;
        }

        let mounted = true;
        const save = () => {
            if (!filling.current) {
                setStored(writeDraft(key, readFields(form)));
            }
        };
        const reset = () => setStored(false);
        const submit = () => forgetDraftOnceSaved(key, reset);

        // Inertia's Form listens for changes only after its children's effects have run, and a
        // microtask runs right after them, before anyone can type.
        queueMicrotask(() => {
            if (!mounted) {
                return;
            }

            original.current = readFields(form);
            const draft = readDraft(key);

            if (draft !== null) {
                fillFields(form, draft);
                setStored(true);
            }
        });

        form.addEventListener('input', save);
        form.addEventListener('change', save);
        form.addEventListener('submit', submit);
        form.addEventListener('reset', reset);

        return () => {
            mounted = false;
            form.removeEventListener('input', save);
            form.removeEventListener('change', save);
            form.removeEventListener('submit', submit);
            form.removeEventListener('reset', reset);
        };
    }, [key]);

    const startOver = () => {
        const form = root.current?.closest('form');

        if (!form || !window.confirm('Clear what you typed and start over?')) {
            return;
        }

        filling.current = true;
        fillFields(form, original.current);

        // The select and checkbox primitives report their change a moment later. The reset event
        // makes Inertia's Form count itself as unchanged, and hides the note.
        window.setTimeout(() => {
            filling.current = false;
            forgetDraft(key);
            form.dispatchEvent(new Event('reset'));
        });
    };

    return (
        <div ref={root} className={cn(!stored && 'hidden', className)}>
            <UnsavedChanges when={when && !stored} onChange={onChange} />
            <p className="text-muted-foreground flex flex-wrap items-center gap-x-1 text-sm">
                Your draft is saved on this device.
                <Button
                    type="button"
                    variant="link"
                    className="h-auto p-0"
                    onClick={startOver}
                >
                    Start over
                </Button>
            </p>
        </div>
    );
}
