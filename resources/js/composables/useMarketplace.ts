/**
 * Identitas visual toko: inisial + warna netral (design.md §3.4), tanpa meniru logo merek asli.
 */
export interface MarketplaceStyle {
    initial: string;
    bg: string;
}

const styles: Record<string, MarketplaceStyle> = {
    shopify: { initial: 'S', bg: 'bg-mp-shopify' },
};

export function marketplaceStyle(code: string): MarketplaceStyle {
    return styles[code] ?? { initial: code.charAt(0).toUpperCase(), bg: 'bg-ink-muted' };
}
