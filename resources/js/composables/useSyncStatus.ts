import type { BadgeTone } from '@/components/StatusBadge.vue';
import type { SyncStatus } from '@/types';

/** Label status sinkron satu produk dengan Shopify. Dipakai di Stok Pusat dan Integrasi Shopify agar selalu sama. */
export const syncStatusView: Record<SyncStatus, { tone: BadgeTone; label: string }> = {
    verified: { tone: 'green', label: 'Tersinkron' },
    pending: { tone: 'blue', label: 'Menunggu dikirim' },
    checking: { tone: 'yellow', label: 'Memeriksa' },
    conflict: { tone: 'red', label: 'Konflik' },
    error: { tone: 'red', label: 'Gagal' },
};
