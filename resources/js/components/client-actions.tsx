import { Form } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    bulkDestroy,
    destroy,
    resetEdits,
    update,
} from '@/routes/trading/clients';
import type { ListFilterValues, TradingClientSummary } from '@/types';

const fields = [
    { name: 'full_name', label: 'Name', type: 'text', maxLength: 255 },
    { name: 'email', label: 'Email', type: 'email', maxLength: 255 },
    { name: 'phone', label: 'Phone', type: 'tel', maxLength: 50 },
    { name: 'country', label: 'Country', type: 'text', maxLength: 100 },
] as const;

export function EditClient({ client }: { client: TradingClientSummary }) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline" size="sm">
                    Edit
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>Edit client</DialogTitle>
                <DialogDescription>
                    Changes are saved in this app only, not on the trading
                    platform. Syncs keep the fields you edit.
                </DialogDescription>

                <Form
                    {...update.form(client.user_id)}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            {fields.map((field) => (
                                <div key={field.name} className="grid gap-2">
                                    <Label htmlFor={field.name}>
                                        {field.label}
                                    </Label>
                                    <Input
                                        id={field.name}
                                        name={field.name}
                                        type={field.type}
                                        maxLength={field.maxLength}
                                        defaultValue={client[field.name] ?? ''}
                                    />
                                    <InputError message={errors[field.name]} />
                                </div>
                            ))}
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button disabled={processing}>Save</Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>

                {client.edits !== null && (
                    <Form
                        {...resetEdits.form(client.user_id)}
                        options={{ preserveScroll: true }}
                        onSuccess={() => setOpen(false)}
                    >
                        {({ processing }) => (
                            <Button
                                variant="link"
                                className="px-0"
                                disabled={processing}
                            >
                                Use platform values
                            </Button>
                        )}
                    </Form>
                )}
            </DialogContent>
        </Dialog>
    );
}

export function DeleteClient({
    client,
    filters,
}: {
    client: TradingClientSummary;
    /** List filters to return to. */
    filters?: ListFilterValues;
}) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button variant="destructive" size="sm">
                    Delete
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>
                    Delete {client.full_name ?? client.email ?? client.user_id}?
                </DialogTitle>
                <DialogDescription>
                    The client and their records are hidden in this app and no
                    longer synced. Nothing changes on the trading platform. You
                    can restore them from the Deleted list.
                </DialogDescription>
                <Form {...destroy.form(client.user_id, { query: filters })}>
                    {({ processing }) => (
                        <DialogFooter className="gap-2">
                            <DialogClose asChild>
                                <Button type="button" variant="secondary">
                                    Cancel
                                </Button>
                            </DialogClose>
                            <Button variant="destructive" disabled={processing}>
                                Delete client
                            </Button>
                        </DialogFooter>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

export function DeleteClients({
    ids,
    filters,
    onDeleted,
}: {
    ids: string[];
    filters: ListFilterValues;
    onDeleted: () => void;
}) {
    const [open, setOpen] = useState(false);
    const label = ids.length === 1 ? '1 client' : `${ids.length} clients`;

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="destructive" size="sm">
                    Delete selected
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>Delete {label}?</DialogTitle>
                <DialogDescription>
                    The clients and their records are hidden in this app and no
                    longer synced. Nothing changes on the trading platform. You
                    can restore them from the Deleted list.
                </DialogDescription>
                <Form
                    {...bulkDestroy.form({ query: filters })}
                    onSuccess={() => {
                        setOpen(false);
                        onDeleted();
                    }}
                >
                    {({ processing, errors }) => (
                        <>
                            {ids.map((id) => (
                                <input
                                    key={id}
                                    type="hidden"
                                    name="ids[]"
                                    value={id}
                                />
                            ))}
                            <InputError message={Object.values(errors)[0]} />
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button
                                    variant="destructive"
                                    disabled={processing}
                                >
                                    Delete {label}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
