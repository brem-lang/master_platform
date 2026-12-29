import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import { DataTable } from '@/components/data-table';
import type { Column } from '@/components/data-table';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import { formatDateTime, formatNumber } from '@/lib/format';
import {
    destroy,
    index,
    store,
    toggle,
    update,
} from '@/routes/trading/platforms';
import type { TradingPlatform } from '@/types';

const columns: Column<TradingPlatform>[] = [
    {
        header: 'Name',
        cell: (platform) => (
            <span className="font-medium">{platform.name}</span>
        ),
    },
    { header: 'URL', cell: (platform) => platform.url },
    { header: 'Secret', cell: () => 'Set' },
    {
        header: 'Status',
        cell: (platform) => (
            <Badge variant={platform.is_active ? 'default' : 'secondary'}>
                {platform.is_active ? 'Active' : 'Paused'}
            </Badge>
        ),
    },
    {
        header: 'Clients',
        cell: (platform) => formatNumber(platform.clients),
        numeric: true,
    },
    {
        header: 'Last synced',
        cell: (platform) =>
            platform.last_synced_at === null
                ? 'Not yet'
                : formatDateTime(platform.last_synced_at),
    },
    {
        header: 'Last changed',
        cell: (platform) =>
            formatDateTime(platform.updated_at) +
            (platform.updated_by ? ` by ${platform.updated_by}` : ''),
    },
    {
        header: 'Actions',
        pinned: true,
        cell: (platform) => (
            <div className="flex gap-2">
                <PlatformDialog platform={platform} />
                <Form
                    {...toggle.form(platform.id)}
                    options={{ preserveScroll: true }}
                >
                    {({ processing }) => (
                        <>
                            <input
                                type="hidden"
                                name="is_active"
                                value={platform.is_active ? 0 : 1}
                            />
                            <Button
                                size="sm"
                                variant="outline"
                                disabled={processing}
                            >
                                {platform.is_active ? 'Pause' : 'Resume'}
                            </Button>
                        </>
                    )}
                </Form>
                <DeletePlatforms platforms={[platform]} trigger="Delete" />
            </div>
        ),
    },
];

export default function TradingPlatforms({
    platforms,
}: {
    platforms: TradingPlatform[];
}) {
    const [picked, setPicked] = useState<number[]>([]);
    const selected = platforms.filter(({ id }) => picked.includes(id));

    const selectColumn: Column<TradingPlatform> = {
        header: 'Select',
        headerCell: (
            <Checkbox
                aria-label="Select all platforms"
                checked={
                    selected.length === platforms.length ||
                    (selected.length > 0 && 'indeterminate')
                }
                onCheckedChange={(checked) =>
                    setPicked(
                        checked === true ? platforms.map(({ id }) => id) : [],
                    )
                }
            />
        ),
        cell: (platform) => (
            <Checkbox
                aria-label={`Select ${platform.name}`}
                checked={picked.includes(platform.id)}
                onCheckedChange={(checked) =>
                    setPicked(
                        checked === true
                            ? [...picked, platform.id]
                            : picked.filter((id) => id !== platform.id),
                    )
                }
            />
        ),
    };

    return (
        <>
            <Head title="Platforms" />
            <div className="flex flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Platforms"
                        description="The trading platforms that clients are synced from. Pausing one keeps its data; deleting one removes it."
                    />
                    <PlatformDialog />
                </div>
                {selected.length > 0 && (
                    <div className="flex items-center gap-3 text-sm">
                        <span>{selected.length} selected</span>
                        <DeletePlatforms
                            platforms={selected}
                            trigger="Delete selected"
                            onDeleted={() => setPicked([])}
                        />
                    </div>
                )}
                <DataTable
                    columns={[selectColumn, ...columns]}
                    rows={platforms}
                    rowKey={(platform) => String(platform.id)}
                    empty="No platforms yet. Add one to start syncing."
                />
            </div>
        </>
    );
}

/** Edits the given platform, or adds one. */
function PlatformDialog({ platform }: { platform?: TradingPlatform }) {
    const [open, setOpen] = useState(false);
    const [url, setUrl] = useState(platform?.url ?? '');
    const keepsSecret = platform !== undefined && url === platform.url;

    return (
        <Dialog
            open={open}
            onOpenChange={(value) => {
                setOpen(value);
                setUrl(platform?.url ?? '');
            }}
        >
            <DialogTrigger asChild>
                {platform ? (
                    <Button size="sm" variant="outline">
                        Edit
                    </Button>
                ) : (
                    <Button>Add platform</Button>
                )}
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>
                    {platform ? 'Edit platform' : 'Add platform'}
                </DialogTitle>
                <DialogDescription>
                    The connection is tested first. It is only saved if the
                    platform accepts it.
                </DialogDescription>
                <Form
                    {...(platform ? update.form(platform.id) : store.form())}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="name">Name</Label>
                                <Input
                                    id="name"
                                    name="name"
                                    defaultValue={platform?.name}
                                    maxLength={100}
                                    required
                                />
                                <InputError message={errors.name} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="url">API URL</Label>
                                <Input
                                    id="url"
                                    name="url"
                                    type="url"
                                    value={url}
                                    onChange={(event) =>
                                        setUrl(event.target.value)
                                    }
                                    placeholder="https://"
                                    maxLength={255}
                                    required
                                />
                                <InputError message={errors.url} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="secret">API secret</Label>
                                <Input
                                    id="secret"
                                    name="secret"
                                    type="password"
                                    autoComplete="new-password"
                                    placeholder={
                                        keepsSecret
                                            ? 'Leave empty to keep the saved secret'
                                            : undefined
                                    }
                                    maxLength={1000}
                                    required={!keepsSecret}
                                />
                                <InputError message={errors.secret} />
                            </div>
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button disabled={processing}>
                                    {processing ? 'Testing…' : 'Save'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

/** Permanent, so the word "delete" has to be typed first. */
function DeletePlatforms({
    platforms,
    trigger,
    onDeleted,
}: {
    platforms: TradingPlatform[];
    trigger: string;
    onDeleted?: () => void;
}) {
    const [open, setOpen] = useState(false);
    const [typed, setTyped] = useState('');
    const label =
        platforms.length === 1
            ? platforms[0].name
            : `${platforms.length} platforms`;

    return (
        <Dialog
            open={open}
            onOpenChange={(value) => {
                setOpen(value);
                setTyped('');
            }}
        >
            <DialogTrigger asChild>
                <Button size="sm" variant="destructive">
                    {trigger}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>Delete {label}?</DialogTitle>
                <DialogDescription>
                    This permanently removes the saved connection and everything
                    synced from it: clients, their records and any edits made
                    here. It cannot be undone. Nothing changes on the trading
                    platform. To only stop syncing, use Pause instead.
                </DialogDescription>
                {platforms.length > 1 && (
                    <ul className="max-h-40 list-disc overflow-y-auto pl-5 text-sm">
                        {platforms.map((platform) => (
                            <li key={platform.id}>{platform.name}</li>
                        ))}
                    </ul>
                )}
                <Form
                    {...destroy.form()}
                    options={{ preserveScroll: true }}
                    onSuccess={() => {
                        setOpen(false);
                        onDeleted?.();
                    }}
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            {platforms.map((platform) => (
                                <input
                                    key={platform.id}
                                    type="hidden"
                                    name="ids[]"
                                    value={platform.id}
                                />
                            ))}
                            <div className="grid gap-2">
                                <Label htmlFor="confirm-delete">
                                    Type delete to confirm
                                </Label>
                                <Input
                                    id="confirm-delete"
                                    value={typed}
                                    onChange={(event) =>
                                        setTyped(event.target.value)
                                    }
                                    autoComplete="off"
                                />
                                <InputError
                                    message={Object.values(errors)[0]}
                                />
                            </div>
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button
                                    variant="destructive"
                                    disabled={
                                        processing ||
                                        typed.trim().toLowerCase() !== 'delete'
                                    }
                                >
                                    {processing ? 'Deleting…' : 'Delete'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

TradingPlatforms.layout = {
    breadcrumbs: [{ title: 'Platforms', href: index() }],
};
