---
paths:
    - 'resources/js/**'
---

# Js

## Gate controls on server-computed abilities

Show a control only when the page's props say the actor may use it: `can.create` on the page, `role.can.update` on a row, `auth.can.viewRoles` in the shared props. The server computes each ability with the Gate from the same policy ability the controller authorizes, so the UI never shows a control the server refuses. Never decide visibility from permission or role names; the server does not send them, and `FrontendAbilitiesTest` fails on `permissions.includes('...')` and its variants. A control the server refuses for a reason outside the policy, such as a protected record's invariant, may also hide on the record's own fields (`!role.is_protected`).

## Use the shared Auth contract

The shared `auth` prop (`AuthProps`) holds the signed-in user, `null` for a guest, and `can`, the navigation abilities. A page a guest can reach handles `auth.user === null`; a page behind `auth` reads the user with `useAuthUser()`.

## Build screens from shadcn/ui primitives

Every control and data display comes from the shadcn/ui primitives in `resources/js/components/ui` (configured by `components.json`): `Button`, `Input`, `Label`, `Select`, `Textarea`, `Checkbox`, `RadioGroup`, `Table`, `Dialog`, and the rest. Never hand-build a `<button>`, `<input>`, `<label>`, `<select>`, `<textarea>`, `<table>`, or `<dialog>` in a page, partial, or component; for a hidden form field, use `<Input type="hidden">`. Give a `Textarea` its height with `min-h-32`, because it grows with its text and ignores `rows`.

- When the primitive you need is missing, add it with the shadcn CLI, for example `npx shadcn@latest add table`, and commit the file it creates. Never write a look-alike by hand.
- A list table's buttons go in `TableActionsHead` and `TableActionsCell` from `@/components/table-actions`, which stay on screen while the table scrolls sideways on a phone (`tests/Browser/PhoneLayoutTest.php`).
- Adapt a primitive through its variants (`variant="ghost"`, `size="icon"`) and `className`, which `cn()` merges over its defaults. Never fork it inside a page.
- Change a primitive itself in `components/ui` only for a change the whole app should share.

The template's linter (`vp check`, oxlint's `react/forbid-elements`) flags a hand-built element in the editor as you type, and `FrontendPrimitivesTest` (`tests/ShipKit`) fails on one outside `components/ui` in `composer ci:check`, naming the primitive to use and, when the project does not have it yet, the command that adds it. Record a file that genuinely needs raw markup, such as a printable receipt, in `shipkit.architecture.raw_element_exceptions` with the reason.

## Enable a save button only when there is something to save

A form that edits or creates something keeps its submit button disabled until the form has changes, and while it is submitting: `disabled={processing || !isDirty}` with `<Form>`, or `disabled={form.processing || !form.isDirty}` with `useForm`. A `Checkbox` inside `<Form>` does not mark the form changed; use `useForm` for a form that has one. Saving an unchanged form only reloads the page, and a button that wakes up as you type tells you the change was noticed. Actions are not edits, so a sign-in, confirmation, delete, revoke, or two-factor button keeps `disabled={processing}` only; a sign-in form also cannot rely on `isDirty`, because browser autofill does not always mark it changed. `FrontendPrimitivesTest` fails on a `pages/{feature}/partials/edit-*.tsx` or `create-*.tsx` dialog whose form never reads `isDirty`; review covers forms with other names, such as the profile page.

## Reach for these when the screen needs them

Read `.ai/rules/js-extras.md` before building a file upload (`FileDropzone`), a form that takes more than a minute to fill in (`FormDraft`), a dialog taller than a phone (`FormDialogContent`), or a feature that edits on full pages instead of in dialogs.

## Protect unsaved changes

A form that reads `isDirty` renders `<UnsavedChanges when={isDirty && !processing} />` from `@/components/unsaved-changes` inside itself, so a link, a refresh, or closing the tab asks first. A dialog also asks before Escape, a click outside, or Cancel closes it:

```tsx
const [open, setOpen] = useState(false);
const unsaved = useUnsavedChanges(setOpen);

<Dialog open={open} onOpenChange={unsaved.onOpenChange}>
    … <UnsavedChanges when={isDirty && !processing} onChange={unsaved.track} />
```

Close the dialog after a save with `setOpen(false)`, which does not ask. A `<Form>` that stays on screen after saving sets `setDefaultsOnSuccess` or `resetOnSuccess`, because otherwise it still counts as changed. The browser's Back button inside the app does not ask: Inertia has no event to stop it. `FrontendPrimitivesTest` fails on a page or partial that reads `isDirty` without the guard, or a `FormDraft` in its place.

## Show dates with the shared helpers

The server sends dates as ISO 8601. Show a moment with `dateTime()` from `@/lib/date-time` or `relativeTime()` from `@/lib/relative-time`, in the reader's time zone. Show a date without a time, such as a due date, with `calendarDate()`, and give a date input `calendarDay()`: `new Date()` would move it to the day before for readers west of Greenwich.

## Give navigation items an icon

Every item in a navigation list, the main sidebar and the Settings menu alike, has a `lucide-react` icon (`icon: Users`), so the lists scan at a glance and collapse to icons on a narrow screen.

A feature's item in the main sidebar is the default export of `resources/js/navigation/{feature}.ts`, which the sidebar finds by itself: `export default { title: 'Suppliers', href: index(), icon: Truck, viewable: 'Supplier' } satisfies FeatureNavItem;`. `viewable` names the model whose policy's `viewAny` decides who sees it; leave it out when every signed-in user may open the page. Never add a feature to `app-sidebar.tsx`, so features built at the same time do not conflict.

An item in the Settings menu needs an entry in `NavigationAbilities` only when some signed-in users may not open its page; one everyone may open goes straight into the list. For a restricted item, also compute the boolean with the Gate in `HandleInertiaRequests`, list the item only when `auth.can` allows it, run `composer types:generate`, and update the `auth.can` shapes `InertiaAuthPermissionsTest` pins.

## Build list pages from the list components

A page that lists records (an `index` page) is built from the same pieces, so every list searches, filters, and pages the same way:

- `ListToolbar` from `@/components/list-toolbar`: a search box that searches as you type, with the page's filters as its children;
- `ListFilter` from `@/components/list-filter`: one choice of options, or all of them;
- `useListFilters(filters)` from `@/hooks/use-list-filters`: `apply({ search })` reloads the page with the filters in the URL, so a filtered list can be shared, bookmarked, and paged;
- the feature's table partial, built from `Table`, with `TableEmptyRow` from `@/components/table-empty-row` when it has no rows: its message says when filters hide every row, and `onClearFilters` then offers to clear them;
- `ListPagination` from `@/components/list-pagination` under a paginated list.

The page receives the filters it was rendered with as a `filters` prop (see the `responses` rule) and passes them straight to `useListFilters`. Settings → Users is the example: search by name or email, a role filter, and pagination.

A table column holds a value that fits on a line. On a desktop every column shows without scrolling the table, even with a long name or email address in every row (`tests/Browser/PagesTest.php`); let a name or address wrap (`whitespace-normal` on the cell, `wrap-anywhere` and `min-w-40` on the text, as in `roles-table.tsx`), and combine related values, such as email and phone, in one column when they do not fit. Text longer than that, such as a note or a message body, is cut to one line in the table and read in full in a dialog or on its own page, or the records are shown as cards instead: on a phone a wrapped paragraph becomes a tall strip beside the pinned actions.

## Keep browser code out of rendering

The server renders every page too, where `window` and `document` do not exist. Read them in an effect or an event handler, never while a component renders or a module loads; what the whole app listens for goes in `resources/js/lib/listen-in-browser.ts`. One mistake at load stops the rendering server, and the app then hides it by rendering in the browser only. `tests/Browser/ServerRenderingTest.php` renders every page on the server.

## Wrap app pages in PageContainer

A routable page that gets the bare `AppLayout` (the `default` case of `layout` in `resources/js/app.tsx`) wraps its content in `<PageContainer>` from `@/components/page-container`; without it the page renders flush against the sidebar and screen edge. Settings, auth, welcome, and error pages are laid out by their own case and need none. `FrontendPrimitivesTest` fails on a page that misses it; record a page that is meant to run edge to edge in `shipkit.architecture.pages_without_container` with the reason.

## Organize pages by controller action

A file at `pages/{feature}/{action}.tsx` is a routable page named after the controller action that renders it, in its feature's folder and never an audience's such as `pages/staff/` or `pages/admin/` (see the `routes` rule): `index`, `create`, `edit`, or `show`. A page that serves more than one action, such as an index with create, edit, and delete, reads its props and composes partials; it does not hold form or table markup. A single-form page, such as an auth screen, may hold its own form.

## Keep files short by splitting them as they grow

A page stays at or under 200 lines and any other frontend file at or under 400; `FrontendFileLengthTest` fails above that. Split before you reach the limit, not after: move each section, dialog, table, or form into its own partial in the feature's `partials/` folder, and the page's state and handlers into a `use-{feature}.ts` hook beside them, so the page only reads its props and composes the pieces. The vendored primitives in `components/ui` are exempt. A file that must stay long goes in `shipkit.architecture.long_frontend_files` in `config/shipkit.php` with the reason.

## Keep page pieces in a partials folder

Place a feature's pieces in `pages/{feature}/partials/`, named for the action they submit to: `create-{model}-dialog.tsx` (store), `edit-{model}-dialog.tsx` (update), `delete-{model}-dialog.tsx` (destroy), and `{models}-table.tsx` (index list). A partial for a non-CRUD route is named for its action, such as `leave-team-dialog.tsx`, and a shared piece within the feature for what it shows, such as `team-role-select.tsx`. Partials use named exports and are never passed to `Inertia::render()`. A component used by a single page or feature lives in that feature's `partials/`. Move it to `components/` only when a second feature uses it; `components/ui` is for primitives.

## Import payload types generated from PHP

Every server-provided prop type is generated from its PHP props class into `resources/js/types/generated.ts` and exported through `@/types`. A page types its props as `{Page}Props` and reads shared props from `usePage().props`, which is typed as `SharedProps`. Hand-written files in `resources/js/types` hold only client-side types, such as layout props or a JSON response from a Fortify endpoint. To change a payload, change the PHP class and run `composer types:generate`; a partial that needs part of a payload takes a `Pick<>` of the generated type.
