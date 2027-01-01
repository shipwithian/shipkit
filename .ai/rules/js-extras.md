---
paths:
    - 'resources/js/components/file-dropzone.tsx'
    - 'resources/js/components/form-draft.tsx'
    - 'resources/js/components/form-dialog.tsx'
---

# Frontend pieces some screens need

## Keep a draft of a long form

A form that takes more than a minute or so to fill in, or that people start on one day and finish on another, renders `<FormDraft>` from `@/components/form-draft` where it would render `<UnsavedChanges>`, near the top of the form:

```tsx
<FormDraft name="new-order" when={isDirty && !processing} />
```

It keeps the answers in this browser (`localStorage`) for seven days after the last edit, so a refresh, a closed tab, or a closed dialog loses nothing, and says so beside a Start over button. Saving the form, Start over, and signing out clear it. In a dialog, also pass `onChange={unsaved.track}`: when the browser blocks storage, the form asks before closing, as any other does.

- Name the draft after the form, and add the record's id when it edits one (`order-${order.id}`), so one record's answers never appear on another. Drafts are kept apart by account.
- Passwords, one-time codes, card numbers, and files are never stored. Put `data-no-draft` on, or around, any other field that should not stay on a shared computer, such as a health or ID number.
- A short form keeps `UnsavedChanges`: a draft that comes back unasked is a surprise there.
- A public page without the app bundle follows the same rules in its own script: seven days, a visible Start over, and a form that works when storage is blocked.

`tests/Browser/FormDraftTest.php` covers the component.

## Give a long dialog a fixed heading and footer

A dialog form that can be taller than a phone's screen uses `FormDialogContent` and `FormDialogBody` from `@/components/form-dialog` instead of `DialogContent`, so only the fields scroll and the submit button stays in reach. Mark a field that may stay empty with `optional` on its `FormField`.

## Take files through FileDropzone

Every upload uses `FileDropzone` (`@/components/file-dropzone`) in a `FormField`, so people can drag, paste, or pick a file, and see what they chose:

```tsx
<FormField
    name="photo"
    label="Photo"
    hint="PNG or JPG, up to 2 MB"
    error={errors.photo}
>
    {(control) => (
        <FileDropzone
            {...control}
            accept="image/png,image/jpeg"
            maxBytes={2 * 1024 * 1024}
            progress={progress}
        />
    )}
</FormField>
```

State the types and the limit in the `hint`, and validate the same ones on the server (see the `requests` rule). For a type browsers name differently, such as CSV, list the extension too: `accept="text/csv,.csv"`. `<Form>` reads the files from the input; with `useForm`, set them from `onFilesChange`. `multiple` submits an array. `FrontendPrimitivesTest` fails on a bare `<Input type="file">`.

## Use full pages when the feature edits on its own screens

A feature that creates and edits on dedicated screens instead of in dialogs uses `index.tsx`, `create.tsx`, `show.tsx`, and `edit.tsx`, and shares the form fields between create and edit through `partials/{model}-fields.tsx`. Dialog-based features such as roles keep `create-`, `edit-`, and `delete-{model}-dialog.tsx` partials.
