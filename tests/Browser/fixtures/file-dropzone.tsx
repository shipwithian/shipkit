import { createInertiaApp, Form } from '@inertiajs/react';
import { FileDropzone } from '@/components/file-dropzone';
import { FormField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { focusFirstErrorAfterSubmit } from '@/lib/focus-first-error';

/** A form with each kind of drop zone, for FileDropzoneTest. No page of the app has one yet. */
function FileDropzoneFixture() {
    return (
        <main className="mx-auto max-w-md p-4">
            <h1>Files</h1>
            <Form action="/file-dropzone" method="post" resetOnSuccess>
                {({ errors, isDirty, processing, progress }) => (
                    <div className="grid gap-4">
                        <FormField
                            name="photo"
                            label="Photo"
                            hint="PNG, up to 1 KB"
                            error={errors.photo}
                        >
                            {(control) => (
                                <FileDropzone
                                    {...control}
                                    accept="image/png"
                                    maxBytes={1024}
                                    progress={progress}
                                />
                            )}
                        </FormField>
                        <FormField
                            name="documents"
                            label="Documents"
                            error={errors.documents}
                        >
                            {(control) => (
                                <FileDropzone {...control} multiple />
                            )}
                        </FormField>
                        <Button disabled={processing || !isDirty}>
                            Upload
                        </Button>
                    </div>
                )}
            </Form>
        </main>
    );
}

void createInertiaApp({ resolve: () => FileDropzoneFixture });

focusFirstErrorAfterSubmit();
