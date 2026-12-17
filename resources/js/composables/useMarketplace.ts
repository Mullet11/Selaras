/**
 * Identitas visual toko simulasi: inisial + warna jalur netral (design.md §3.4).
 * Tidak meniru warna/logo merek asli.
 */
export interface MarketplaceStyle {
    initial: string;
    bg: string;
    text: string;
}

const styles: Record<string, MarketplaceStyle> = {
    shopee: { initial: 'S', bg: 'bg-mp-shopee', text: 'text-mp-shopee' },
    tokopedia: { initial: 'T', bg: 'bg-mp-tokopedia', text: 'text-mp-tokopedia' },
    tiktok: { initial: 'K', bg: 'bg-mp-tiktok', text: 'text-mp-tiktok' },
};

export function marketplaceStyle(code: string): MarketplaceStyle {
    return styles[code] ?? { initial: code.charAt(0).toUpperCase(), bg: 'bg-ink-muted', text: 'text-ink-muted' };
}

/** Nama tanpa akhiran "(simulasi)", untuk tempat yang sempit. */
export function shortMarketplaceName(name: string): string {
    return name.replace(/\s*\(simulasi\)\s*/i, '');
}
