<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\MataAnggaran;
use App\Models\Product;
use App\Services\AuditLogger;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function search(Request $request)
    {
        // Get the search query
        $searchTerm = $request->get('searchTerm');

        // Ensure that the search term is treated as a string for product_id comparison
        $products = Product::where('is_active', true)
            ->where(function ($query) use ($searchTerm) {
                $query->where('product_name', 'LIKE', '%'.$searchTerm.'%')
                    ->orWhereRaw('CAST(product_id AS CHAR) LIKE ?', ['%'.$searchTerm.'%'])
                    ->orWhere('barcode', 'LIKE', '%'.$searchTerm.'%');
            })
            ->get()
            ->map(function (Product $product) {
                // The row template is built client-side, so the barcode travels as JSON.
                $product->setAttribute('barcode', $product->getBarcodeBase64());

                return $product;
            });

        // Return the search result as JSON
        return response()->json($products);
    }

    // Menampilkan halaman produk
    public function index(Request $request)
    {
        $limit = 100;
        $page = $request->input('page', 1);
        $offset = ($page - 1) * $limit;

        // Ambil produk berdasarkan offset dan limit
        $products = Product::offset($offset)->limit($limit)->get();

        // Ambil total produk untuk menghitung navigasi halaman
        $totalProducts = Product::count();
        $totalPages = ceil($totalProducts / $limit);

        // Ambil semua kategori untuk form tambah produk
        $categories = Category::all();

        $categories = Category::with('products')->get();

        $mataAnggaran = MataAnggaran::where('is_active', true)->orderBy('kode')->get();

        return view('contents.produk', compact('products', 'categories', 'page', 'totalPages', 'mataAnggaran'));
    }

    // Fungsi untuk menyimpan produk baru
    public function store(Request $request, AuditLogger $audit)
    {
        // Validasi data input
        $request->validate([
            'product_name' => 'required|string|max:255',
            'barcode' => 'nullable|string|max:64|unique:products,barcode',
            'category_id' => 'required|exists:categories,category_id',
            'quantity_in_stock' => 'required|integer|min:0',
            'harga_beli' => 'required|integer|min:0',
            'harga_jual' => 'required|integer|min:0',
            'has_expiry' => 'nullable|boolean',
            'expiry_warning_days' => 'nullable|integer|min:0|max:3650',
            'expiry_date' => 'nullable|date',
            'gambar' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'deskripsi' => 'nullable|string',
            'kode_perkiraan' => 'nullable|string|max:255',
            'jenis_permintaan' => ['nullable', 'in:fotocopy,konsumsi,atk'],
            'is_layanan' => 'nullable|boolean',
            'mata_anggaran_id' => 'nullable|exists:mata_anggaran,id',
        ]);

        // Cek apakah produk dengan nama yang sama sudah ada (case-insensitive)
        $productExists = Product::whereRaw('LOWER(product_name) = ?', [strtolower($request->product_name)])->exists();

        if ($productExists) {
            return redirect()->back()->withErrors(['product_name' => 'Produk dengan nama yang sama sudah ada.'])->withInput();
        }

        // Simpan data produk (whitelist; is_active/created_by tidak dari client)
        $data = $request->only([
            'product_name', 'barcode', 'category_id', 'quantity_in_stock',
            'harga_beli', 'harga_jual', 'deskripsi', 'kode_perkiraan',
            'jenis_permintaan', 'mata_anggaran_id',
        ]);
        $data['is_layanan'] = $request->boolean('is_layanan');
        if ($request->hasFile('gambar')) {
            $imageName = time().'.'.$request->gambar->extension();
            $request->gambar->move(public_path('products'), $imageName);
            $data['gambar'] = 'products/'.$imageName;  // Store the path in the database
        }

        $data['created_by'] = $request->user()->user_id;
        $data['is_active'] = true;
        $data['has_expiry'] = $request->boolean('has_expiry');
        $data['expiry_warning_days'] = (int) ($request->input('expiry_warning_days') ?? 30);
        $product = Product::create($data);

        // Opening batch gets the expiry date when the product is perishable.
        if ($request->filled('expiry_date') && $product->batches()->exists()) {
            $product->batches()->oldest('id')->first()->update([
                'expiry_date' => $request->date('expiry_date')->toDateString(),
            ]);
        }

        $audit->record('produk.dibuat', 'products', $product->product_id, null, $product->only([
            'product_id', 'product_name', 'barcode', 'category_id', 'quantity_in_stock',
            'harga_beli', 'harga_jual', 'deskripsi', 'kode_perkiraan',
        ]));

        return redirect()->route('products.index')->with('success', 'Produk berhasil ditambahkan.');
    }

    // Fungsi untuk mengedit produk
    public function update(Request $request, $id, AuditLogger $audit)
    {
        // Validasi input
        $request->validate([
            'product_name' => 'required|string|max:255',
            'barcode' => ['nullable', 'string', 'max:64', Rule::unique('products', 'barcode')->ignore($id, 'product_id')],
            'category_id' => 'required|exists:categories,category_id',
            'harga_beli' => 'required|numeric|min:0',
            'harga_jual' => 'required|numeric|min:0',
            'has_expiry' => 'nullable|boolean',
            'expiry_warning_days' => 'nullable|integer|min:0|max:3650',
            'gambar' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'deskripsi' => 'nullable|string',
            'kode_perkiraan' => 'nullable|string|max:255',
            'jenis_permintaan' => ['nullable', 'in:fotocopy,konsumsi,atk'],
            'is_layanan' => 'nullable|boolean',
            'mata_anggaran_id' => 'nullable|exists:mata_anggaran,id',
        ]);

        // Temukan produk berdasarkan ID
        $product = Product::findOrFail($id);

        if (strtolower($product->product_name) != strtolower($request->product_name)) {
            $productExists = Product::whereRaw('LOWER(product_name) = ?', [strtolower($request->product_name)])->exists();

            if ($productExists) {
                return redirect()->back()->withErrors(['product_name' => 'Produk dengan nama yang sama sudah ada.'])->withInput();
            }
        }

        // Whitelist kolom yang boleh diubah; stok, is_active, dan created_by
        // tidak pernah datang dari form ini.
        $data = $request->only([
            'product_name', 'barcode', 'category_id', 'harga_beli', 'harga_jual', 'deskripsi', 'kode_perkiraan',
            'jenis_permintaan', 'mata_anggaran_id',
        ]);
        $data['is_layanan'] = $request->boolean('is_layanan');

        // Master produk dan harga hanya boleh diubah Admin; Kasir hanya
        // menerima/menghapus stok lewat aksi terpisah.
        if ($request->has('is_active')) {
            $data['is_active'] = $request->boolean('is_active');
        }

        $data['harga_beli'] = (float) str_replace(['.', ','], ['', '.'], $request->harga_beli);
        $data['harga_jual'] = (float) str_replace(['.', ','], ['', '.'], $request->harga_jual);
        $data['has_expiry'] = $request->boolean('has_expiry');
        $data['expiry_warning_days'] = (int) ($request->input('expiry_warning_days') ?? 30);

        // Stock is never edited here; it only moves through receipts,
        // disposals, returns, or opname (spec §7.2).

        // Jika ada file gambar yang diupload
        if ($request->hasFile('gambar')) {
            $imageName = time().'.'.$request->gambar->extension();
            $request->gambar->move(public_path('assets/images'), $imageName);
            $data['gambar'] = 'assets/images/'.$imageName;
        } else {
            // Jika tidak ada gambar yang diupload, tetap gunakan gambar lama
            $data['gambar'] = $product->gambar;
        }

        $before = $product->only(['product_name', 'barcode', 'category_id', 'quantity_in_stock', 'harga_beli', 'harga_jual', 'deskripsi', 'kode_perkiraan']);

        // Update produk
        $product->update($data);

        $audit->record('produk.diubah', 'products', $product->product_id, $before, $product->only([
            'product_name', 'barcode', 'category_id', 'quantity_in_stock', 'harga_beli', 'harga_jual', 'deskripsi', 'kode_perkiraan',
        ]));

        // Redirect ke halaman produk dengan pesan sukses
        return redirect()->route('products.index')->with('success', 'Produk berhasil diperbarui.');
    }

    public function nonaktifkan($id, AuditLogger $audit)
    {
        $product = Product::where('product_id', $id)->firstOrFail();
        $before = $product->only(['product_name', 'is_active']);

        $product->update(['is_active' => false]);

        $audit->record('produk.dinonaktifkan', 'products', $product->product_id, $before, [
            'product_name' => $product->product_name,
            'is_active' => false,
        ]);

        return redirect()->route('products.index')->with('success', 'Produk berhasil dinonaktifkan.');
    }

    // ProductController.php

    public function storeCategory(Request $request)
    {
        $request->validate([
            'category_name' => 'required|string|max:255',
            'jenis_piutang' => ['nullable', 'in:pertokoan,konsinyasi,perkopian'],
        ]);

        Category::create([
            'category_name' => $request->category_name,
            'jenis_piutang' => $request->input('jenis_piutang', 'pertokoan'),
        ]);

        return redirect()->route('products.index')->with('success', 'Kategori berhasil ditambahkan.');
    }

    public function destroyCategory($category_id)
    {
        // Temukan kategori berdasarkan ID
        $category = Category::find($category_id);

        // Jika kategori tidak ditemukan, kembalikan respons error
        if (! $category) {
            return response()->json(['error' => 'Kategori tidak ditemukan.'], 404);
        }

        // Periksa apakah kategori memiliki produk
        if ($category->products()->count() > 0) {
            return response()->json(['error' => 'Tidak dapat menghapus kategori ini karena masih ada produk yang terkait.'], 400);
        }

        // Hapus kategori
        $category->delete();

        return response()->json(['success' => 'Kategori berhasil dihapus.']);
    }

    public function terimaStok(Request $request, $id, StockService $stock)
    {
        $data = $request->validate([
            'qty' => 'required|integer|min:1',
            'unit_cost' => 'nullable|numeric|min:0',
            'expiry_date' => 'nullable|date',
            'supplier_name' => 'nullable|string|max:255',
            'note' => 'nullable|string|max:255',
        ]);

        $product = Product::findOrFail($id);

        $stock->receive(
            $product,
            (int) $data['qty'],
            (float) ($data['unit_cost'] ?? $product->harga_beli),
            isset($data['expiry_date']) ? $data['expiry_date'] : null,
            null,
            $data['supplier_name'] ?? null,
            $data['note'] ?? null,
        );

        return redirect()->route('products.index')->with('success', 'Penerimaan stok dicatat.');
    }

    public function hapusStok(Request $request, $id, StockService $stock)
    {
        $data = $request->validate([
            'qty' => 'required|integer|min:1',
            'reason' => 'required|string|max:255',
        ]);

        $product = Product::findOrFail($id);
        $stock->dispose($product, (int) $data['qty'], $data['reason']);

        return redirect()->route('products.index')->with('success', 'Penghapusan stok dicatat.');
    }

    public function printBarcode(Request $request)
    {
        // Validasi input
        $request->validate([
            'product_id' => 'required',
            'print_quantity' => 'required|integer|min:1',
        ]);

        // Ambil produk berdasarkan product_id
        $product = Product::findOrFail($request->product_id);

        // Hitung jumlah barcode berdasarkan jumlah lembar (pastikan bilangan bulat)
        $lembar = (int) floor($request->print_quantity); // Pastikan angka bulat (tidak ada float)
        $quantity = $lembar * 44; // 1 lembar = 44 barcode

        // Render view untuk menampilkan barcode
        return view('barcode_preview', compact('product', 'quantity'));
    }

    // public function printBarcode(Request $request)
    // {
    //     // Validasi input
    //     $request->validate([
    //         'product_id' => 'required',
    //         'print_quantity' => 'required|integer|min:1',
    //     ]);

    //     // Ambil produk berdasarkan product_id
    //     $product = Product::findOrFail($request->product_id);
    //     $quantity = $request->print_quantity;

    //     // Render view dengan variabel 'isPrint' sebagai tanda print preview
    //     return view('products.index', compact('product', 'quantity'))->with('isPrint', true);
    // }
}
