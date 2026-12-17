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

/** Paginator Laravel lewat API Resource (data + meta). */
export interface Paginated<T> {
    data: T[];
    meta: {
        current_page: number;
        last_page: number;
        total: number;
        from: number | null;
        to: number | null;
        links: { url: string | null; label: string; active: boolean }[];
    };
}

export interface MarketplaceOption {
    id: number;
    code: string;
    name: string;
}

export interface Product {
    id: number;
    sku: string;
    name: string;
    category: string;
    price: number;
    min_stock: number;
    quantity?: number | null;
    listed_marketplace_ids?: number[];
}

/** Isian form produk (Tambah/Ubah). */
export type ProductFormData = {
    sku: string;
    name: string;
    category: string;
    price: number | string;
    min_stock: number | string;
    initial_stock?: number | string;
    marketplaces: number[];
};

export interface Listing {
    id: number;
    product_id: number;
    marketplace_id: number;
    synced_qty: number;
    is_listed: boolean;
    synced_at: string | null;
}

export interface StockRow {
    id: number;
    sku: string;
    name: string;
    min_stock: number;
    quantity: number;
    updated_at: string | null;
    listings: Listing[];
}

/** Kolom untuk komponen DataTable. */
export interface TableColumn {
    key: string;
    label: string;
    align?: 'left' | 'right';
}
