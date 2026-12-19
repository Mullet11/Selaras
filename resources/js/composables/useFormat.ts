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

const shortDayFormatter = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short' });
const timeFormatter = new Intl.DateTimeFormat('id-ID', { hour: '2-digit', minute: '2-digit' });

/** Tanggal + jam tanpa tahun, untuk kolom sempit: "15 Des, 17.47". */
export function formatShortDateTime(iso: string | null): string {
    if (!iso) return '—';
    const d = new Date(iso);
    return `${shortDayFormatter.format(d)}, ${timeFormatter.format(d)}`;
}

/** Waktu relatif singkat: "3 dtk lalu", "5 mnt lalu", "2 jam lalu"; lebih dari sehari: "15 Des, 17.47". */
export function formatRelative(iso: string | null, now: number = Date.now()): string {
    if (!iso) return 'belum pernah';
    const seconds = Math.max(0, Math.round((now - new Date(iso).getTime()) / 1000));
    if (seconds < 60) return `${seconds} dtk lalu`;
    const minutes = Math.round(seconds / 60);
    if (minutes < 60) return `${minutes} mnt lalu`;
    const hours = Math.round(minutes / 60);
    if (hours < 24) return `${hours} jam lalu`;
    return formatShortDateTime(iso);
}

const dateFormatter = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short' });

/** Tanggal pendek untuk sumbu grafik: "17 Des". Menerima YYYY-MM-DD. */
export function formatShortDate(ymd: string): string {
    const [y, m, d] = ymd.split('-').map(Number);
    return dateFormatter.format(new Date(y, m - 1, d));
}

/** Selisih bertanda: "+20", "−2" (tanda minus asli, design.md §8.8). */
export function formatDelta(delta: number): string {
    return delta > 0 ? `+${formatNumber(delta)}` : delta < 0 ? `−${formatNumber(Math.abs(delta))}` : '0';
}
