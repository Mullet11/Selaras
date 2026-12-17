export type StockStatus = 'aman' | 'menipis' | 'habis';

/**
 * Status stok sesuai design.md §3.3:
 * - Habis: stok = 0
 * - Menipis: 0 < stok ≤ batas minimum
 * - Aman: stok > batas minimum
 */
export function stockStatus(quantity: number, minStock: number): StockStatus {
    if (quantity <= 0) return 'habis';
    if (quantity <= minStock) return 'menipis';
    return 'aman';
}

export const stockStatusLabel: Record<StockStatus, string> = {
    aman: 'Aman',
    menipis: 'Menipis',
    habis: 'Habis',
};

export function useStockStatus() {
    return { stockStatus, stockStatusLabel };
}
