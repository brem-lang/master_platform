export function formatMoney(value: string | number | null): string {
    return value === null
        ? '—'
        : Number(value).toLocaleString(undefined, {
              minimumFractionDigits: 2,
              maximumFractionDigits: 2,
          });
}

export function formatNumber(value: string | number | null): string {
    return value === null
        ? '—'
        : Number(value).toLocaleString(undefined, { maximumFractionDigits: 6 });
}

export function formatDateTime(value: string | null): string {
    return value === null ? '—' : new Date(value).toLocaleString();
}

export function formatLabel(value: string | null): string {
    return value === null ? '—' : value.replaceAll('_', ' ');
}
