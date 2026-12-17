import type { LucideIcon } from 'lucide-vue-next';

export type Role = 'owner' | 'admin_gudang' | 'staf';

/** Data pengguna login yang dikirim server: hanya id, nama, peran (tanpa email/password). */
export interface User {
    id: number;
    name: string;
    role: Role;
    role_label: string;
    avatar?: string;
}

/** Flag izin dari server. Hanya untuk menampilkan/menyembunyikan menu, bukan pengamanan. */
export interface Can {
    manageProducts: boolean;
    manageStock: boolean;
    cancelOrders: boolean;
    viewAudit: boolean;
    manageUsers: boolean;
    viewReports: boolean;
    oversellTest: boolean;
}

export interface Auth {
    user: User | null;
    can: Can | null;
}

export interface Flash {
    success: string | null;
    error: string | null;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavItem {
    title: string;
    href: string;
    icon?: LucideIcon;
    isActive?: boolean;
}

export interface SharedData {
    name: string;
    auth: Auth;
    flash: Flash;
    ziggy: {
        location: string;
        url: string;
        port: null | number;
        defaults: Record<string, unknown>;
        routes: Record<string, string>;
    };
    [key: string]: unknown;
}

export type BreadcrumbItemType = BreadcrumbItem;

/** Kolom untuk komponen DataTable. */
export interface TableColumn {
    key: string;
    label: string;
    align?: 'left' | 'right';
}
