# Stok dicatat per batch penerimaan

Status: accepted

FIFO ditunda, tetapi rekap kedaluwarsa bulanan menuntut pengetahuan batch mana yang kedaluwarsa, sehingga stok dicatat per penerimaan (qty, harga beli, tanggal kedaluwarsa) dan penjualan mengambil batch terdekat kedaluwarsa. `products.quantity_in_stock` menjadi cache; buku pergerakan stok menjadi sumber kebenaran.

## Consequences

- Stok tidak lagi boleh diedit langsung dari halaman produk.
- Stok awal perlu snapshot batch sekali saat go-live.
- Produk yang pernah terjual tidak boleh dihapus, hanya dinonaktifkan.
