<?php

namespace App\Models;

use App\Models\Concerns\HasCreator;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Milon\Barcode\DNS1D;

class Product extends Model
{
    use HasCreator, HasFactory;

    protected $primaryKey = 'product_id';
    public $incrementing = false; // Supaya product_id tidak auto-increment

    protected $fillable = [
        'product_name',
        'barcode',
        'category_id',
        'jenis_permintaan',
        'is_layanan',
        'quantity_in_stock',
        'gambar',
        'harga_beli',
        'harga_jual',
        'deskripsi',
        'kode_perkiraan',
        'mata_anggaran_id',
        'is_active',
        'has_expiry',
        'expiry_warning_days',
        'created_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'has_expiry' => 'boolean',
        'is_layanan' => 'boolean',
    ];

    // Event saat produk sedang dibuat
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($product) {
            $product->product_id = self::generateProductId();
        });

        // A new product with opening stock starts with a saldo-awal batch so
        // every later stock change has a batch to move (spec §7.2).
        static::created(function (Product $product) {
            if ((int) $product->quantity_in_stock <= 0 || $product->batches()->exists()) {
                return;
            }

            $receivedAt = now();
            $receipt = StockReceipt::create([
                'received_at' => $receivedAt,
                'note' => 'Saldo awal produk baru',
                'created_by' => auth()->id(),
            ]);

            $batch = ProductBatch::create([
                'product_id' => $product->product_id,
                'stock_receipt_id' => $receipt->id,
                'expiry_date' => null,
                'qty_received' => $product->quantity_in_stock,
                'qty_remaining' => $product->quantity_in_stock,
                'unit_cost' => $product->harga_beli,
                'received_at' => $receivedAt,
            ]);

            StockMovement::create([
                'product_id' => $product->product_id,
                'batch_id' => $batch->id,
                'type' => 'masuk',
                'qty' => $product->quantity_in_stock,
                'unit_cost' => $product->harga_beli,
                'reason' => 'Saldo awal',
                'reference_type' => 'stock_receipt',
                'reference_id' => $receipt->id,
                'occurred_at' => $receivedAt,
                'created_by' => auth()->id(),
            ]);
        });
    }

    private static function generateProductId()
    {
        $today = now(); // Ambil tanggal saat ini
        $datePart = $today->format('ymd'); // Format YYMMDD
        
        // Ambil nomor urut berdasarkan tanggal dan ambil tiga digit terakhir
        $count = self::whereDate('created_at', $today)->count(); 
        $orderPart = str_pad($count + 1, 3, '0', STR_PAD_LEFT); // Nomor urut diisi dengan 0 di depan

        return $datePart . $orderPart; // Gabungkan semua
    }

    

    public const JENIS_PERMINTAAN = [
        'fotocopy' => 'Fotocopy',
        'konsumsi' => 'Barang Konsumsi',
        'atk' => 'ATK/Materai/Prangko/dll',
    ];

    public function mataAnggaran()
    {
        return $this->belongsTo(MataAnggaran::class);
    }

    // A product belongs to a category
    public function category()
    {
        return $this->belongsTo(Category::class, 'category_id', 'category_id');
    }

    // A product has one stock record
    public function stock()
    {
        return $this->hasOne(Stock::class, 'product_id', 'product_id');
    }

    // A product can appear in many order details
    public function orderDetails()
    {
        return $this->hasMany(OrderDetail::class, 'product_id', 'product_id');
    }

    public function batches()
    {
        return $this->hasMany(ProductBatch::class, 'product_id', 'product_id');
    }

    public function stockMovements()
    {
        return $this->hasMany(StockMovement::class, 'product_id', 'product_id');
    }

    // Fungsi untuk generate barcode dalam base64
    public function getBarcodeBase64()
    {
        $barcode = new DNS1D();
        $barcodeBase64 = $barcode->getBarcodePNG((string)$this->product_id, 'C128', 3, 50, [0, 0, 0], False);
        return $barcodeBase64;
    }
}
