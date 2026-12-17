// Format angka dan waktu dengan locale id-ID (design.md §10): Rp15.500, 17 Des 2026.

const rupiahFormatter = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 });
const numberFormatter = new Intl.NumberFormat('id-ID');
const dateTimeFormatter = new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short' });

export function formatRupiah(value: number): string {
    return rupiahFormatter.format(value).replace(/\s/g, '');
}

export function formatNumber(value: number): string {
    return numberFormatter.format(value);
}

export function formatDateTime(iso: string | null): string {
    return iso ? dateTimeFormatter.format(new Date(iso)) : '—';
}

/** Waktu relatif singkat: "3 dtk lalu", "5 mnt lalu", "2 jam lalu". */
export function formatRelative(iso: string | null, now: number = Date.now()): string {
    if (!iso) return 'belum pernah';
    const seconds = Math.max(0, Math.round((now - new Date(iso).getTime()) / 1000));
    if (seconds < 60) return `${seconds} dtk lalu`;
    const minutes = Math.round(seconds / 60);
    if (minutes < 60) return `${minutes} mnt lalu`;
    const hours = Math.round(minutes / 60);
    if (hours < 24) return `${hours} jam lalu`;
    return formatDateTime(iso);
}
