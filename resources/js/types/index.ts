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
    viewAudit: boolean;
    manageUsers: boolean;
    viewReports: boolean;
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
    /** URL foto produk; null bila belum ada foto (tampil placeholder). */
    image_url?: string | null;
    quantity?: number | null;
    linked_marketplace_ids?: number[];
}

/** Isian form produk (Tambah/Ubah). */
export type ProductFormData = {
    sku: string;
    name: string;
    category: string;
    price: number | string;
    min_stock: number | string;
    initial_stock?: number | string;
    /** Foto baru (opsional). */
    image: File | null;
    /** Hanya saat ubah: hapus foto yang ada. */
    remove_image?: boolean;
    /** Spoofing method untuk ubah dengan multipart (PUT tidak bisa membawa file). */
    _method?: 'put';
};

/** pending = menunggu dikirim, verified = sudah dibaca ulang dan cocok, checking = menunggu kepastian. */
export type SyncStatus = 'pending' | 'verified' | 'checking' | 'conflict' | 'error';

export interface Listing {
    id: number;
    product_id: number;
    marketplace_id: number;
    synced_qty: number;
    sync_status: SyncStatus;
    synced_at: string | null;
}

export interface StockRow {
    id: number;
    sku: string;
    name: string;
    category?: string;
    image_url?: string | null;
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

/** Paginator Laravel biasa (->paginate()->through()), tanpa API Resource. */
export interface LaravelPaginator<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: { url: string | null; label: string; active: boolean }[];
}

export type OrderStatus = 'completed' | 'cancelled' | 'needs_review';

export interface Option {
    value: string;
    label: string;
}

export interface OrderRow {
    id: number;
    code: string;
    marketplace: MarketplaceOption;
    created_at: string | null;
    item_qty: number;
    total: number;
    status: OrderStatus;
    status_label: string;
}

export interface MovementRow {
    id: number;
    created_at: string | null;
    user: string | null;
    product: string | null;
    qty_before: number;
    qty_after: number;
    delta: number;
    source: string;
    source_label: string;
    order_id: number | null;
    order_code: string | null;
    marketplace_code: string | null;
    reason: string | null;
    note: string | null;
}

export interface ManagedUser {
    id: number;
    name: string;
    email: string;
    role: Role;
    role_label: string;
    is_active: boolean;
    last_login_at: string | null;
    is_me: boolean;
}

export type UserFormData = {
    name: string;
    email: string;
    role: Role | '';
    password: string;
    password_confirmation: string;
};

export interface OrderDetailItem {
    id: number;
    product_id: number;
    name: string | null;
    sku: string | null;
    category?: string | null;
    image_url?: string | null;
    qty: number;
    unit_price: number;
    subtotal: number;
}

/** Detail pesanan (halaman detail dan panel di samping daftar). */
export interface OrderDetail {
    id: number;
    code: string;
    marketplace: MarketplaceOption;
    created_by: string | null;
    created_at: string | null;
    cancelled_at: string | null;
    status: OrderStatus;
    status_label: string;
    /** Status pembayaran dan pengiriman di Shopify, contoh: "Dibayar, belum dikirim". */
    external_status: string | null;
    /** Alasan pesanan perlu ditinjau, atau catatan barang yang tidak dihitung. */
    review_note: string | null;
    total: number;
    items: OrderDetailItem[];
}

export interface OrderMovement {
    id: number;
    created_at: string | null;
    product: string | null;
    source_label: string;
    qty_before: number;
    qty_after: number;
    delta: number;
}

export interface OrderDetailProps {
    order: OrderDetail;
    movements: OrderMovement[];
}
