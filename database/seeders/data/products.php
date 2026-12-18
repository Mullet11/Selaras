<?php

/*
 * Data produk DEMO Toko Kirana (fashion muslim + kosmetik).
 * Harga demo hasil riset 18 Des 2026; sebagian perkiraan, lihat UAS\data-produk-fashion-kosmetik.md
 *
 * Kolom: [SKU, nama, kategori, harga Rupiah, stok awal, stok minimum]
 * Stok sengaja dibuat beragam: beberapa "Menipis" (stok ≤ stok minimum) dan 3 "Habis" (stok 0)
 * agar status di dasbor terlihat saat demo.
 */

return [
    // Hijab: perputaran cepat, stok tinggi
    ['HJB-001', 'Pashmina Ceruty Babydoll 180x70', 'Hijab', 45000, 78, 15],
    ['HJB-002', 'Pashmina Ceruty Premium Jahit Tepi', 'Hijab', 67500, 52, 12],
    ['HJB-003', 'Pashmina Inner 2in1 Ceruty', 'Hijab', 96000, 34, 10],
    ['HJB-004', 'Bergo Instan Jersey', 'Hijab', 55000, 61, 12],
    ['HJB-005', 'Bergo Instan Ceruty Rayon', 'Hijab', 120000, 7, 10],       // menipis
    ['HJB-006', 'Hijab Segi Empat Voal Polos', 'Hijab', 35000, 80, 15],
    ['HJB-007', 'Pashmina Plisket Ceruty', 'Hijab', 50000, 44, 12],
    ['HJB-008', 'Pashmina Tencel Premium', 'Hijab', 164000, 0, 8],          // habis
    ['HJB-009', 'Ciput Rajut Polos', 'Hijab', 15000, 72, 15],
    ['HJB-010', 'Manset Tangan (Handsock)', 'Hijab', 45500, 39, 10],

    // Pakaian: gamis/dress stok kecil, kaos & bawahan lebih banyak
    ['BJU-001', 'Gamis Rayon Polos', 'Pakaian', 151000, 18, 5],
    ['BJU-002', 'Gamis Rajut Premium Oversize', 'Pakaian', 242100, 3, 5],   // menipis
    ['BJU-003', 'Kaos Oversize Katun Unisex', 'Pakaian', 89000, 64, 12],
    ['BJU-004', 'Hoodie Oversize Wanita', 'Pakaian', 109000, 26, 8],
    ['BJU-005', 'Blouse Polo Linen Rempel', 'Pakaian', 120000, 22, 6],
    ['BJU-006', 'Celana Kulot Highwaist', 'Pakaian', 95000, 35, 8],
    ['BJU-007', 'Rok Plisket Panjang', 'Pakaian', 85000, 29, 8],
    ['BJU-008', 'Tunik Katun Motif', 'Pakaian', 135000, 16, 5],
    ['BJU-009', 'Setelan Muslimah Sporty 3in1', 'Pakaian', 179450, 12, 5],
    ['BJU-010', 'Outer Brukat', 'Pakaian', 150000, 15, 5],
    ['BJU-011', 'Dress Semi Ceruty', 'Pakaian', 299000, 0, 4],              // habis
    ['BJU-012', 'Kemeja Oversize Wanita', 'Pakaian', 110000, 24, 6],

    // Aksesoris
    ['AKS-001', 'Bros Hijab Mawar', 'Aksesoris', 31000, 55, 10],
    ['AKS-002', 'Kalung Liontin Mutiara', 'Aksesoris', 15000, 40, 10],
    ['AKS-003', 'Tas Hobo Anyaman', 'Aksesoris', 100000, 2, 5],             // menipis
    ['AKS-004', 'Tote Bag Kanvas', 'Aksesoris', 65000, 31, 8],
    ['AKS-005', 'Dompet Lipat Wanita', 'Aksesoris', 75000, 20, 6],
    ['AKS-006', 'Peniti Hijab isi 12', 'Aksesoris', 10000, 76, 15],

    // Skincare
    ['SKN-001', 'Azarine Cicamide Barrier Sunscreen Moisturiser SPF35', 'Skincare', 39000, 58, 12],
    ['SKN-002', 'Azarine Calm My Acne Sunscreen Moisturiser SPF35', 'Skincare', 39000, 47, 12],
    ['SKN-003', 'Hanasui Collagen Water Sunscreen SPF50', 'Skincare', 35000, 42, 10],
    ['SKN-004', 'Emina Sun Battle SPF30', 'Skincare', 34000, 36, 10],
    ['SKN-005', 'Implora Perfect Shield Sunscreen SPF40', 'Skincare', 38000, 28, 10],
    ['SKN-006', 'Emina Bright Stuff Face Wash', 'Skincare', 22000, 60, 12],
    ['SKN-007', 'Somethinc Niacinamide Serum', 'Skincare', 99000, 19, 6],
    ['SKN-008', 'Glad2Glow Pomegranate Serum', 'Skincare', 45000, 33, 8],
    ['SKN-009', 'The Originote Hyalucera Moisturizer', 'Skincare', 39000, 45, 10],
    ['SKN-010', 'Wardah Nature Daily Aloe Hydramild Moisturizer', 'Skincare', 30000, 38, 10],
    ['SKN-011', 'Scarlett Whitening Facial Wash', 'Skincare', 75000, 21, 6],
    ['SKN-012', 'Implora Brightening Serum', 'Skincare', 30000, 27, 8],
    ['SKN-013', 'Wardah Lightening Paket Essentials', 'Skincare', 133000, 4, 6], // menipis

    // Makeup
    ['MKP-001', 'Wardah Colorfit Ultralight Matte Lipstick', 'Makeup', 49500, 32, 8],
    ['MKP-002', 'Wardah Exclusive Matte Lipstick', 'Makeup', 42000, 25, 8],
    ['MKP-003', 'Wardah Intense Matte Lipstick', 'Makeup', 50000, 6, 8],    // menipis
    ['MKP-004', 'Wardah Colorfit Velvet Matte Lip Mousse', 'Makeup', 45000, 30, 8],
    ['MKP-005', 'Implora Urban Lip Cream Matte', 'Makeup', 25000, 54, 12],
    ['MKP-006', 'Emina Creamatte', 'Makeup', 45000, 37, 10],
    ['MKP-007', 'Purbasari Hi-Matte Lip Cream', 'Makeup', 45000, 23, 8],
    ['MKP-008', 'Make Over Powerstay Transferproof Matte Lip Cream', 'Makeup', 99000, 0, 5], // habis
    ['MKP-009', 'Wardah Long Lasting Lipstick', 'Makeup', 51500, 17, 6],
];
