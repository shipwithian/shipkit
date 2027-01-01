---
paths:
    - 'resources/js/**'
    - 'resources/css/**'
---

# Design

An internal page follows the pages beside it. This is for the choices those do not settle.

## A new public page

Start from something specific, never the average: name who uses it and the one thing they came to do, follow one reference closely (a page in this app, the brand, or a product the user names), and put the brand into the tokens of `resources/css/app.css`, light and dark. Build with real content, then do one pass that only removes.

Leave out what has no reason on this page: cards around everything or inside cards, a centred hero with a pill and three equal cards, made-up numbers, logos, or testimonials, badges and dots that never change, gradients and glows, small uppercase labels over every heading, emoji or sparkles as icons, and elements that fade in on scroll.

## Colour

Use the tokens: `text-muted-foreground`, `bg-muted`, `text-success`, `text-destructive`, and `text-destructive-foreground` only on `bg-destructive`. A new meaning gets a token in `:root`, `.dark`, and `@theme`. When the contrast check fails, change the token's lightness. Colour never carries a meaning alone.

## Fields and errors

```tsx
<FormField name="email" label="Email address" error={errors.email}>
    {(control) => <Input {...control} type="email" autoComplete="email" />}
</FormField>
```

- `FormField` ties label, hint, and error to the control, and a failed submit moves focus by itself. A control outside one sets `aria-invalid` and `aria-describedby`.
- An error says what to do: "Enter your email address". A placeholder is an example; a rule is a `hint`.
- Set `type`, `autoComplete`, and `inputMode`, and `spellCheck={false}` on emails and codes.

## Every state

- **Empty:** say what would be here and offer to add the first one. A filter that hides everything says so.
- **Loading:** the button keeps its place ("Saving…"); a deferred prop shows a skeleton of its shape.
- **Long:** names wrap or truncate without breaking the row; a flex child that truncates needs `min-w-0`.
- **Destructive:** confirm what cannot be undone, naming the thing, with the verb on the button.
- **Addressable:** search, filters, tabs, and pages live in the URL.

A control that does nothing yet is not shown.

## Interactions

- **Undo beats "Are you sure?".** What can be reversed happens at once, with `toast.success('Supplier archived', { action: { label: 'Undo', onClick: restore } })` from `sonner` in `onSuccess`, and no flash toast as well.
- **A switch that saves by itself changes at once,** with an Inertia optimistic update. Inside a form it waits for Save.
- **The control fits the choice:** a switch for on or off, radio buttons up to about five options, a `Select` above that, search when it is too long to scan.
- **Dragging is a shortcut.** Give each item "Move up" and "Move down" too, announce its new place, and use pointer events, because `draggable` does not work by touch.
- **Repeated work is done in bulk,** with checkboxes and a button that counts: "Archive 12 orders".

## Reach and motion

Everything works by keyboard. An icon-only button has an `aria-label`. A layout with navigation starts with `SkipLink` and has `id="main-content"`. Targets are at least 24 pixels, 44 on a page mostly used by touch. Motion takes 200ms or so, on `transform` and `opacity`, and one started from JavaScript checks `prefers-reduced-motion`. Use `min-h-svh`, not `100vh`, and `tabular-nums` for numbers in a column.

## Words

Write to one person in the fewest words, with one name for one thing everywhere. A button says what it does ("Create role").
