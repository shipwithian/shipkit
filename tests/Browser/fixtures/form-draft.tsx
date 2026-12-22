import { createInertiaApp, Form } from '@inertiajs/react';
import { useState } from 'react';
import { FormDialogBody, FormDialogContent } from '@/components/form-dialog';
import { FormDraft } from '@/components/form-draft';
import { FormField } from '@/components/form-field';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';

/** A long dialog form that keeps a draft, for FormDraftTest. No page of the app has one yet. */
function FormDraftFixture() {
    const [open, setOpen] = useState(false);
    const unsaved = useUnsavedChanges(setOpen);

    return (
        <main className="mx-auto max-w-md p-4">
            <h1>Orders</h1>
            <Dialog open={open} onOpenChange={unsaved.onOpenChange}>
                <DialogTrigger asChild>
                    <Button>New order</Button>
                </DialogTrigger>
                <FormDialogContent
                    title="Create order"
                    description="Say what to send, and where."
                >
                    <Form
                        action="/form-draft"
                        method="post"
                        onSuccess={() => setOpen(false)}
                    >
                        {({ errors, isDirty, processing }) => (
                            <FormDialogBody
                                submitLabel="Create order"
                                canSubmit={isDirty && !processing}
                            >
                                <FormDraft
                                    name="new-order"
                                    when={isDirty && !processing}
                                    onChange={unsaved.track}
                                />
                                <FormField
                                    name="customer"
                                    label="Customer"
                                    error={errors.customer}
                                >
                                    {(control) => <Input {...control} />}
                                </FormField>
                                <FormField
                                    name="notes"
                                    label="Notes"
                                    error={errors.notes}
                                    optional
                                >
                                    {(control) => (
                                        <Textarea
                                            {...control}
                                            className="min-h-96"
                                        />
                                    )}
                                </FormField>
                                <FormField
                                    name="size"
                                    label="Size"
                                    error={errors.size}
                                >
                                    {({ name, ...control }) => (
                                        <Select
                                            name={name}
                                            defaultValue="small"
                                        >
                                            <SelectTrigger {...control}>
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="small">
                                                    Small
                                                </SelectItem>
                                                <SelectItem value="large">
                                                    Large
                                                </SelectItem>
                                            </SelectContent>
                                        </Select>
                                    )}
                                </FormField>
                                <div className="flex items-center gap-2">
                                    <Checkbox id="gift" name="gift" />
                                    <Label htmlFor="gift">Gift wrap</Label>
                                </div>
                                <FormField
                                    name="password"
                                    label="Password"
                                    error={errors.password}
                                >
                                    {(control) => (
                                        <PasswordInput
                                            {...control}
                                            autoComplete="current-password"
                                        />
                                    )}
                                </FormField>
                            </FormDialogBody>
                        )}
                    </Form>
                </FormDialogContent>
            </Dialog>
            <Form action="/form-draft/other" method="post">
                <Button>Save another form</Button>
            </Form>
        </main>
    );
}

void createInertiaApp({ resolve: () => FormDraftFixture });
