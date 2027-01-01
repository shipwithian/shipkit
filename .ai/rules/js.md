---
paths:
    - 'resources/js/**'
---

# Js

The checks refuse raw elements, colours outside the theme, missing save guards, and long files, and say what to do instead. This is what they do not tell you.

## Pages and partials

- `pages/{feature}/{action}.tsx` is a page, named after its controller action. Its pieces are in `partials/` beside it: `create-{model}-dialog.tsx`, `edit-{model}-dialog.tsx`, `delete-{model}-dialog.tsx`, `{models}-table.tsx`. A page with more than one action only composes them. State and handlers that grow go in a `use-{feature}.ts` hook.
- A page is at most 200 lines and other files 400. A piece moves to `components/` when a second feature uses it.
- A page with the bare `AppLayout` wraps its content in `<PageContainer>`.
- Prop types come from PHP through `@/types`. Change the props class and run `composer types:generate`; a partial takes a `Pick<>`.

## Controls the user may use

Show a control only when the server says so: `can.create` on the page, `role.can.update` on a row, `auth.can.viewRoles` in the shared props. Never decide from permission or role names. `auth.user` is `null` for a guest; behind `auth`, read it with `useAuthUser()`.

## Primitives

Build from `resources/js/components/ui`, and add a missing one with `npx shadcn@latest add {name}`. Adapt one through its variants and `className`; change the file only for the whole app. A `Textarea` takes its height from `min-h-32`, not `rows`. Table buttons go in `TableActionsHead` and `TableActionsCell`, which stay on screen on a phone.

## Forms

- A form that edits or creates disables its button with `processing || !isDirty`. Actions such as sign-in, confirm, and delete use `processing` alone. A `Checkbox` inside `<Form>` does not mark it changed; use `useForm` there.
- A form that reads `isDirty` renders `<UnsavedChanges when={isDirty && !processing} />`. In a dialog:

    ```tsx
    const [open, setOpen] = useState(false);
    const unsaved = useUnsavedChanges(setOpen);

    <Dialog open={open} onOpenChange={unsaved.onOpenChange}>
        … <UnsavedChanges when={isDirty && !processing} onChange={unsaved.track} />
    ```

    Close it after a save with `setOpen(false)`. A `<Form>` that stays on screen sets `setDefaultsOnSuccess` or `resetOnSuccess`.

- For a file upload, a form that takes over a minute, a dialog taller than a phone, or editing on full pages, read `.ai/rules/js-extras.md`.

## Lists

Copy Settings → Users: `ListToolbar` with `ListFilter`, `useListFilters(filters)` to keep filters in the URL, the table partial with `TableEmptyRow`, and `ListPagination`. Every column fits a desktop without sideways scrolling, even with long names: let them wrap (`whitespace-normal` on the cell, `wrap-anywhere min-w-40` on the text). Cut long text to one line and show it in full in a dialog or page.

## Navigation

A feature's sidebar item is the default export of `resources/js/navigation/{feature}.ts`, found by itself: `export default { title: 'Suppliers', href: index(), icon: Truck, viewable: 'Supplier' } satisfies FeatureNavItem;`. `viewable` names the model whose `viewAny` decides who sees it. Never edit `app-sidebar.tsx`. A restricted item in the Settings menu also needs its boolean in `NavigationAbilities` and `HandleInertiaRequests`.

## Dates

The server sends ISO 8601. Show a moment with `dateTime()` or `relativeTime()`, and a date without a time with `calendarDate()`, or `calendarDay()` in an input: `new Date()` would show the day before west of Greenwich.

## Server rendering

Pages also render on the server, without `window` or `document`: read them in an effect or a handler, never while rendering or loading a module. Listeners for the whole app go in `resources/js/lib/listen-in-browser.ts`.
