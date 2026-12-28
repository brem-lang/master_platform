import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type Column<T> = {
    header: string;
    /** Shown instead of the header text. */
    headerCell?: ReactNode;
    cell: (row: T) => ReactNode;
    numeric?: boolean;
    /** Keeps the column visible at the right edge while the table scrolls. */
    pinned?: boolean;
};

export function DataTable<T>({
    columns,
    rows,
    rowKey,
    empty,
}: {
    columns: Column<T>[];
    rows: T[];
    rowKey: (row: T) => string;
    empty: string;
}) {
    if (rows.length === 0) {
        return <p className="text-sm text-muted-foreground">{empty}</p>;
    }

    return (
        <div className="overflow-x-auto rounded-lg border">
            <table className="w-full text-sm">
                <thead className="bg-muted/50 text-muted-foreground">
                    <tr>
                        {columns.map((column) => (
                            <th
                                key={column.header}
                                scope="col"
                                className={cn(
                                    'px-3 py-2 text-left font-medium whitespace-nowrap',
                                    column.numeric && 'text-right',
                                    column.pinned && 'sticky right-0 bg-muted',
                                )}
                            >
                                {column.headerCell ?? column.header}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row) => (
                        <tr key={rowKey(row)} className="border-t">
                            {columns.map((column) => (
                                <td
                                    key={column.header}
                                    className={cn(
                                        'px-3 py-2 whitespace-nowrap',
                                        column.numeric &&
                                            'text-right tabular-nums',
                                        column.pinned &&
                                            'sticky right-0 bg-background',
                                    )}
                                >
                                    {column.cell(row)}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
