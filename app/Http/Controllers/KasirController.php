<?php

namespace App\Http\Controllers;

use App\Models\Bagian;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\OrderDetailBatch;
use App\Models\Payment;
use App\Models\Piutang;
use App\Models\Product;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\KasService;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Milon\Barcode\DNS1D;

class KasirController extends Controller
{
    public function search(Request $request)
    {
        // Get the search query
        $searchTerm = $request->get('query');

        // Cocokkan nama, kode barang, atau nomor barcode. Kecocokan persis
        // (hasil scan) diurutkan lebih dulu.
        $products = Product::where('is_active', true)
            ->where(function ($query) use ($searchTerm) {
                $query->where('product_name', 'LIKE', '%'.$searchTerm.'%')
                    ->orWhereRaw('CAST(product_id AS CHAR) LIKE ?', ['%'.$searchTerm.'%'])
                    ->orWhere('barcode', 'LIKE', '%'.$searchTerm.'%');
            })
            ->orderByRaw('CASE WHEN barcode = ? OR CAST(product_id AS CHAR) = ? THEN 0 ELSE 1 END', [$searchTerm, $searchTerm])
            ->get();

        // Return the search result as JSON
        return response()->json($products);
    }

    public function prosesPembayaran(Request $request, AuditLogger $audit, KasService $kas, StockService $stock)
    {
        $data = $request->validate([
            'payment_method' => 'required|string|in:Pembayaran Tunai,Pembayaran QRIS,Pembayaran Potong Gaji',
            'owner_type' => ['nullable', Rule::in(['anggota', 'bagian']), 'required_if:payment_method,Pembayaran Potong Gaji'],
            'user_id' => [
                'nullable',
                'integer',
                'required_if:owner_type,anggota',
                Rule::exists('users', 'user_id')->where('is_active', true),
            ],
            'bagian_id' => [
                'nullable',
                'integer',
                'required_if:owner_type,bagian',
                Rule::exists('bagian', 'id')->where('is_active', true),
            ],
            'pembeli_user_id' => [
                'nullable',
                'integer',
                Rule::exists('users', 'user_id')->where('is_active', true),
            ],
            'peminta_user_id' => [
                'nullable',
                'integer',
                'required_if:owner_type,bagian',
                Rule::exists('users', 'user_id')->where('is_active', true),
            ],
            'products' => 'required|array|min:1',
            'products.*.id' => ['required', 'distinct', Rule::exists('products', 'product_id')->where('is_active', true)],
            'products.*.quantity' => 'required|integer|min:1',
            'peruntukan' => ['nullable', Rule::in(['konsumsi', 'rapat', 'tamu'])],
        ]);

        $paymentMethod = match ($data['payment_method']) {
            'Pembayaran Tunai' => 'cash',
            'Pembayaran QRIS' => 'qris',
            'Pembayaran Potong Gaji' => 'potong_gaji',
        };

        $isPotongGaji = $paymentMethod === 'potong_gaji';
        $ownerType = $isPotongGaji ? $data['owner_type'] : null;
        $ownerId = $ownerType === 'anggota' ? (int) $data['user_id'] : ($ownerType === 'bagian' ? (int) $data['bagian_id'] : null);

        // The requester must be an active member of the charged bagian (spec §6.3).
        $peminta = null;
        if ($ownerType === 'bagian') {
            $peminta = User::findOrFail((int) $data['peminta_user_id']);

            if ((int) $peminta->bagian_id !== $ownerId) {
                throw ValidationException::withMessages([
                    'peminta_user_id' => 'Peminta harus berada di Bagian yang dipilih.',
                ]);
            }
        }

        $pembeliId = $isPotongGaji
            ? ($ownerType === 'anggota' ? $ownerId : $peminta?->user_id)
            : (isset($data['pembeli_user_id']) ? (int) $data['pembeli_user_id'] : null);
        $pemintaId = $ownerType === 'bagian' ? $peminta?->user_id : null;
        $dimintaOleh = $peminta?->name;

        $result = DB::transaction(function () use ($data, $paymentMethod, $ownerType, $ownerId, $pembeliId, $pemintaId, $dimintaOleh, $audit, $kas, $stock) {
            $ids = collect($data['products'])->pluck('id')->all();
            $products = Product::whereIn('product_id', $ids)
                ->lockForUpdate()
                ->get()
                ->keyBy(fn (Product $product) => (string) $product->product_id);

            $lines = [];
            $totalAmount = 0.0;

            foreach ($data['products'] as $line) {
                $product = $products[(string) $line['id']] ?? null;

                if (! $product) {
                    throw ValidationException::withMessages([
                        'products' => 'Produk tidak ditemukan atau sudah tidak aktif.',
                    ]);
                }

                $quantity = (int) $line['quantity'];

                if (! $product->is_layanan && $product->quantity_in_stock < $quantity) {
                    throw ValidationException::withMessages([
                        'products' => 'Stok tidak cukup untuk produk: '.$product->product_name,
                    ]);
                }

                $price = (float) $product->harga_jual;

                if ($price < 0) {
                    throw ValidationException::withMessages([
                        'products' => 'Harga jual produk tidak valid: '.$product->product_name,
                    ]);
                }

                $totalAmount += $quantity * $price;

                $lines[] = [
                    'product' => $product,
                    'quantity' => $quantity,
                    'unit_price' => $price,
                ];
            }

            if ($totalAmount <= 0) {
                throw ValidationException::withMessages([
                    'products' => 'Total pembayaran harus lebih dari nol.',
                ]);
            }

            $order = Order::create([
                'order_date' => now(),
                'user_id' => $ownerType === 'anggota' ? $ownerId : null,
                'pembeli_user_id' => $pembeliId,
                'peminta_user_id' => $pemintaId,
                'peruntukan' => $ownerType === 'bagian' ? ($data['peruntukan'] ?? 'konsumsi') : null,
                'diminta_oleh' => $dimintaOleh,
                'created_by' => auth()->id(),
            ]);

            $orderDetails = [];

            foreach ($lines as $line) {
                $product = $line['product'];

                $detail = OrderDetail::create([
                    'order_id' => $order->order_id,
                    'product_id' => $product->product_id,
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                ]);

                // FEFO allocation + frozen HPP (spec §7.2). Layanan (fotocopy,
                // jilid) tidak menyentuh stok dan tidak punya batch.
                $allocations = $product->is_layanan
                    ? []
                    : $stock->consume($product, $line['quantity'], 'order_details', $detail->order_detail_id);

                $unitCost = 0.0;
                foreach ($allocations as $allocation) {
                    $unitCost += $allocation['qty'] * $allocation['unit_cost'];

                    OrderDetailBatch::create([
                        'order_detail_id' => $detail->order_detail_id,
                        'batch_id' => $allocation['batch_id'],
                        'qty' => $allocation['qty'],
                        'unit_cost' => $allocation['unit_cost'],
                    ]);
                }

                if (! $product->is_layanan) {
                    $detail->update(['unit_cost' => round($unitCost / $line['quantity'], 2)]);
                }

                $orderDetails[] = [
                    'product_name' => $product->product_name,
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'total_price' => $line['quantity'] * $line['unit_price'],
                ];
            }

            $payment = Payment::create([
                'order_id' => $order->order_id,
                'payment_date' => now(),
                'payment_amount' => $totalAmount,
                'payment_method' => $paymentMethod,
                'created_by' => auth()->id(),
            ]);

            $audit->record('pembayaran.dibuat', 'payments', $payment->payment_id, null, [
                'order_id' => $order->order_id,
                'payment_amount' => $totalAmount,
                'payment_method' => $paymentMethod,
            ]);

            if ($paymentMethod === 'potong_gaji') {
                Piutang::create([
                    'user_id' => $ownerType === 'anggota' ? $ownerId : null,
                    'bagian_id' => $ownerType === 'bagian' ? $ownerId : null,
                    'source_type' => 'pembelian',
                    'source_id' => $payment->payment_id,
                    'amount' => $totalAmount,
                    'status' => 'belum_lunas',
                    'period' => Piutang::periodForOwner($ownerType, now()),
                    'created_by' => auth()->id(),
                ]);
            }

            if ($paymentMethod === 'cash') {
                $kas->catat('masuk', $totalAmount, 'penjualan', $payment->payment_id);
            }

            $audit->record('penjualan.dibuat', 'orders', $order->order_id, null, [
                'order_id' => $order->order_id,
                'pembeli_user_id' => $pembeliId,
                'peminta_user_id' => $pemintaId,
                'bagian_id' => $ownerType === 'bagian' ? $ownerId : null,
                'kasir_id' => auth()->id(),
                'payment_method' => $paymentMethod,
                'total' => $totalAmount,
            ]);

            $ownerLabel = match ($ownerType) {
                'anggota' => User::find($ownerId)?->name,
                'bagian' => Bagian::find($ownerId)?->nama,
                default => null,
            };

            return [
                'order' => $order,
                'total' => $totalAmount,
                'order_details' => $orderDetails,
                'owner_label' => $ownerLabel,
                'pembeli_label' => User::find($pembeliId)?->name,
                'peminta_label' => $dimintaOleh,
            ];
        });

        $receiptData = [
            'nama_toko' => config('kasir.nama_toko'),
            'situs' => config('kasir.situs'),
            'alamat' => config('kasir.alamat'),
            'order_id' => $result['order']->order_id,
            'order_date' => \Carbon\Carbon::parse($result['order']->order_date)->format('d/m/Y H:i'),
            'kasir' => auth()->user()?->name ?? '-',
            'payment_method' => $paymentMethod,
            'metode' => config('kasir.label_metode.'.$paymentMethod, $paymentMethod),
            'total_amount' => $result['total'],
            'order_details' => $result['order_details'],
            'owner_type' => $ownerType,
            'owner_label' => $result['owner_label'],
            'pembeli_label' => $result['pembeli_label'],
            'peminta_label' => $result['peminta_label'],
            'diminta_oleh' => $dimintaOleh,
            'periode' => $isPotongGaji ? Piutang::periodForOwner($ownerType, now()) : null,
            'catatan' => config('kasir.catatan'),
        ];

        // Struk dirender di server supaya pratinjau di modal dan hasil cetak
        // memakai markup yang sama persis.
        $receiptData['barcode'] = $this->barcodeFor((string) $result['order']->order_id);
        $receiptData['html'] = view('contents.struk', $receiptData + ['items' => $result['order_details']])->render();

        return response()->json([
            'success' => true,
            'receipt' => $receiptData,
        ]);
    }

    /**
     * Barcode Code128 nomor transaksi. Null bila GD/barcode gagal, supaya
     * pencetakan struk tidak ikut berhenti.
     */
    private function barcodeFor(string $orderId): ?string
    {
        try {
            return (new DNS1D())->getBarcodePNG($orderId, 'C128', 2, 40, [0, 0, 0], true);
        } catch (\Throwable $e) {
            return null;
        }
    }
}
