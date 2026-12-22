import { router } from '@inertiajs/react';
import { logout } from '@/routes';

const PREFIX = 'draft:';
const LIFETIME_MS = 7 * 24 * 60 * 60 * 1000;

/** Each field's values by its name, in the order the form shows them. */
export type DraftValues = Record<string, string[]>;

type Field = HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement;

/** Drafts belong to one account, so people who share a computer never see each other's. */
export function draftKey(
    name: string,
    userId: string | number | undefined,
): string {
    return `${PREFIX}${userId ?? 'guest'}:${name}`;
}

/** The saved values, or null when there are none, they are too old, or they cannot be read. */
export function readDraft(key: string): DraftValues | null {
    try {
        const draft = JSON.parse(localStorage.getItem(key) ?? 'null') as {
            savedAt?: unknown;
            values?: unknown;
        } | null;

        if (
            typeof draft?.savedAt === 'number' &&
            Date.now() - draft.savedAt < LIFETIME_MS &&
            typeof draft.values === 'object' &&
            draft.values !== null
        ) {
            return draft.values as DraftValues;
        }
    } catch {
        // Unreadable or blocked: the form works without a draft.
    }

    forgetDraft(key);

    return null;
}

/** Whether the draft was saved: storage can be blocked or full. */
export function writeDraft(key: string, values: DraftValues): boolean {
    try {
        localStorage.setItem(
            key,
            JSON.stringify({ savedAt: Date.now(), values }),
        );

        return true;
    } catch {
        return false;
    }
}

export function forgetDraft(key: string): void {
    try {
        localStorage.removeItem(key);
    } catch {
        // Blocked storage holds no draft either.
    }
}

/** Forget every draft on this device, at sign-out. */
function forgetAllDrafts(): void {
    try {
        Object.keys(localStorage)
            .filter((key) => key.startsWith(PREFIX))
            .forEach((key) => localStorage.removeItem(key));
    } catch {
        // Blocked storage holds no drafts either.
    }
}

/**
 * Forget the draft once the form being submitted is accepted, and keep it when the server refuses
 * it. This outlives the form, because a successful save often closes its dialog or its page.
 */
export function forgetDraftOnceSaved(key: string, onSaved: () => void): void {
    let visitId: string | undefined;
    const stop = () => stops.forEach((stopListening) => stopListening());
    const stops = [
        router.on('start', ({ detail: { visit } }) => {
            if (visit.method !== 'get') {
                visitId ??= visit.id;
            }
        }),
        router.on('success', ({ detail }) => {
            if (visitId !== undefined && detail.visitId === visitId) {
                forgetDraft(key);
                onSaved();
            }
        }),
        router.on('finish', ({ detail: { visit } }) => {
            if (visitId === undefined || visit.id === visitId) {
                stop();
            }
        }),
    ];

    // Inertia starts the visit while it handles the submit event. When something cancelled it, stop
    // listening, so a later save from another form does not clear this draft.
    window.setTimeout(() => {
        if (visitId === undefined) {
            stop();
        }
    });
}

/** Secrets and files never go in a draft, nor does a field marked `data-no-draft`. */
function belongsInDraft(element: Element): element is Field {
    if (
        !(
            element instanceof HTMLInputElement ||
            element instanceof HTMLTextAreaElement ||
            element instanceof HTMLSelectElement
        ) ||
        element.name === '' ||
        element.closest('[data-no-draft]') !== null
    ) {
        return false;
    }

    // A password field whose text is shown has the type `text`, so its purpose counts too.
    return (
        !['password', 'file', 'hidden', 'submit', 'button'].includes(
            element.type,
        ) && !/password|one-time-code|cc-/.test(element.autocomplete)
    );
}

function isToggle(field: Field): field is HTMLInputElement {
    return field.type === 'checkbox' || field.type === 'radio';
}

function draftFields(form: HTMLFormElement): Field[] {
    return Array.from(form.elements).filter(belongsInDraft);
}

export function readFields(form: HTMLFormElement): DraftValues {
    const values: DraftValues = {};

    for (const field of draftFields(form)) {
        values[field.name] ??= [];

        if (!isToggle(field) || field.checked) {
            values[field.name].push(field.value);
        }
    }

    return values;
}

/** Fill the form in as a person would, so React and Inertia notice each change. */
export function fillFields(form: HTMLFormElement, values: DraftValues): void {
    const seen: Record<string, number> = {};

    for (const field of draftFields(form)) {
        const saved = values[field.name];

        if (!Array.isArray(saved)) {
            continue;
        }

        if (isToggle(field)) {
            if (field.checked !== saved.includes(field.value)) {
                toggle(field);
            }

            continue;
        }

        const index = seen[field.name] ?? 0;
        const value = saved[index];
        seen[field.name] = index + 1;

        if (typeof value === 'string' && value !== field.value) {
            setValue(field, value);
        }
    }
}

/** The Checkbox and RadioGroup primitives are buttons, each followed by a hidden input. */
function toggle(field: HTMLInputElement): void {
    const button = field.previousElementSibling;

    if (button instanceof HTMLButtonElement && button.role !== null) {
        button.click();
    } else {
        field.click();
    }
}

function setValue(field: Field, value: string): void {
    // React replaces `value` on the element itself; the prototype's setter lets it see a change.
    const prototype = Object.getPrototypeOf(field) as object;
    Object.getOwnPropertyDescriptor(prototype, 'value')?.set?.call(
        field,
        value,
    );
    field.dispatchEvent(
        new Event(field instanceof HTMLSelectElement ? 'change' : 'input', {
            bubbles: true,
        }),
    );
}

/** Called once by `app.tsx`, so every way to sign out clears what was typed on this device. */
export function forgetDraftsOnSignOut(): void {
    const { pathname } = new URL(logout().url, window.location.origin);

    router.on('start', ({ detail: { visit } }) => {
        if (visit.method === 'post' && visit.url.pathname === pathname) {
            forgetAllDrafts();
        }
    });
}
