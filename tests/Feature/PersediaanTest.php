<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\OrderDetail;
use App\Models\OrderDetailBatch;
use App\Models\Piutang;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PersediaanTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, array $overrides = []): User
    {
        return User::create(array_merge([
            'nomor_anggota' => strtoupper($role).uniqid(),
            'name' => ucfirst($role),
            'password' => bcrypt('password'),
            'role' => $role,
            'must_change_password' => false,
            'is_active' => true,
        ], $overrides));
    }

    private function category(): Category
    {
        return Category::create(['category_name' => 'Sembako '.uniqid()]);
    }

    private function product(int $stock = 0, int $hargaBeli = 8000, int $hargaJual = 10000): Product
    {
        return Product::create([
            'product_name' => 'Beras '.uniqid(),
            'category_id' => $this->category()->category_id,
            'quantity_in_stock' => $stock,
            'harga_beli' => $hargaBeli,
            'harga_jual' => $hargaJual,
        ]);
    }

    private function stock(): StockService
    {
        return app(StockService::class);
    }

    private function sale(User $kasir, Product $product, int $qty = 1, string $method = 'Pembayaran Tunai', ?User $anggota = null)
    {
        return $this->actingAs($kasir)->postJson(route('kasir.prosespembayaran'), [
            'payment_method' => $method,
            'owner_type' => $anggota ? 'anggota' : null,
            'user_id' => $anggota?->user_id,
            'products' => [['id' => $product->product_id, 'quantity' => $qty]],
        ]);
    }

    public function test_new_product_with_opening_stock_creates_a_balance_batch(): void
    {
        $product = $this->product(7);

        $this->assertSame(1, $product->batches()->count());
        $this->assertSame(7, $product->batches()->first()->qty_remaining);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->product_id,
            'type' => 'masuk',
            'qty' => 7,
        ]);
        $this->assertSame(7, $product->fresh()->quantity_in_stock);
    }

    public function test_snapshot_command_creates_opening_batches_for_legacy_stock(): void
    {
        $admin = $this->user('admin');
        $product = $this->product(9);

        // Simulasikan produk lama: stok ada, ledger batch belum ada.
        StockMovement::query()->delete();
        ProductBatch::query()->delete();

        $this->artisan('stok:snapshot-awal')->assertSuccessful();

        $this->assertSame(1, $product->batches()->count());
        $this->assertSame(9, (int) $product->batches()->first()->qty_remaining);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $product->product_id, 'type' => 'masuk', 'qty' => 9]);
        $this->assertDatabaseHas('stock_receipts', ['created_by' => $admin->user_id]);
    }

    public function test_receiving_stock_creates_batch_and_movement(): void
    {
        $kasir = $this->user('kasir');
        $product = $this->product(0);

        $this->actingAs($kasir)->post(route('products.terimaStok', $product->product_id), [
            'qty' => 12,
            'unit_cost' => 7500,
            'expiry_date' => '2026-12-31',
            'supplier_name' => 'CV Sumber',
        ])->assertRedirect();

        $batch = $product->batches()->firstOrFail();
        $this->assertSame(12, $batch->qty_remaining);
        $this->assertSame('2026-12-31', $batch->expiry_date->format('Y-m-d'));
        $this->assertSame(12, $product->fresh()->quantity_in_stock);
        $this->assertDatabaseHas('stock_movements', ['batch_id' => $batch->id, 'type' => 'masuk', 'qty' => 12]);
    }

    public function test_sale_consumes_fefo_and_freezes_hpp(): void
    {
        $stock = $this->stock();
        $kasir = $this->user('kasir');
        $product = $this->product(0);

        $later = $stock->receive($product, 5, 8000, '2027-06-30');
        $sooner = $stock->receive($product, 5, 9000, '2026-12-01');
        $noExpiry = $stock->receive($product, 5, 7000, null);

        $this->sale($kasir, $product, 7)->assertOk();

        $this->assertSame(0, (int) $sooner->fresh()->qty_remaining);
        $this->assertSame(3, (int) $later->fresh()->qty_remaining);
        $this->assertSame(5, (int) $noExpiry->fresh()->qty_remaining);
        $this->assertSame(8, (int) $product->fresh()->quantity_in_stock);

        $detail = OrderDetail::firstOrFail();
        $this->assertSame(8714.29, round((float) $detail->unit_cost, 2));
        $this->assertSame(2, OrderDetailBatch::where('order_detail_id', $detail->order_detail_id)->count());
    }

    public function test_sale_is_rejected_when_batches_are_insufficient_and_rolls_back(): void
    {
        $kasir = $this->user('kasir');
        $product = $this->product(10);

        $this->stock()->dispose($product, 9, 'Rusak', null, 'penghapusan', null);

        $this->sale($kasir, $product, 5)->assertStatus(422);

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(1, (int) $product->fresh()->quantity_in_stock);
    }

    public function test_disposal_requires_reason_and_reduces_stock(): void
    {
        $this->expectException(ValidationException::class);

        $this->stock()->dispose($this->product(5), 2, '');
    }

    public function test_disposal_writes_off_oldest_batches(): void
    {
        $product = $this->product(5);
        $batch = $product->batches()->first();

        $value = $this->stock()->dispose($product, 2, 'Kemasan rusak');

        $this->assertSame(16000.0, $value);
        $this->assertSame(3, (int) $batch->fresh()->qty_remaining);
        $this->assertSame(3, (int) $product->fresh()->quantity_in_stock);
        $this->assertDatabaseHas('stock_movements', ['batch_id' => $batch->id, 'type' => 'penghapusan', 'qty' => -2]);
    }

    public function test_member_return_of_good_stock_returns_to_batch_and_credits_tagihan(): void
    {
        $kasir = $this->user('kasir');
        $anggota = $this->user('anggota');
        $product = $this->product(10);

        $this->sale($kasir, $product, 3, 'Pembayaran Potong Gaji', $anggota)->assertOk();
        $detail = OrderDetail::firstOrFail();

        $return = $this->stock()->returnAnggota($detail, 2, true, 'Salah ambil');

        $this->assertSame('layak_jual', $return->condition);
        $this->assertSame('tagihan', $return->refund_method);
        $this->assertSame(9, (int) $product->fresh()->quantity_in_stock);
        $this->assertDatabaseHas('piutang', [
            'source_type' => 'penyesuaian',
            'amount' => -20000,
            'user_id' => $anggota->user_id,
        ]);
        $this->assertDatabaseHas('stock_movements', ['type' => 'retur_anggota', 'qty' => 2]);
    }

    public function test_bad_return_is_a_loss_without_increasing_stock(): void
    {
        $kasir = $this->user('kasir');
        $product = $this->product(10);
        $this->sale($kasir, $product, 2)->assertOk();
        $detail = OrderDetail::firstOrFail();

        $stockBefore = (int) $product->fresh()->quantity_in_stock;
        $this->stock()->returnAnggota($detail, 1, false, 'Kemasan pecah');

        $this->assertSame($stockBefore, (int) $product->fresh()->quantity_in_stock);
        $this->assertDatabaseHas('returns', ['condition' => 'tidak_layak', 'refund_method' => 'tunai']);
        $this->assertDatabaseHas('kas_transaksi', ['arah' => 'keluar', 'source_type' => 'retur', 'amount' => 10000]);
        $this->assertDatabaseHas('stock_movements', ['type' => 'penghapusan', 'qty' => -1]);
    }

    public function test_return_cannot_exceed_the_sold_quantity(): void
    {
        $kasir = $this->user('kasir');
        $product = $this->product(10);
        $this->sale($kasir, $product, 2)->assertOk();
        $detail = OrderDetail::firstOrFail();

        $this->stock()->returnAnggota($detail, 1, true, 'Retur satu');

        $this->expectException(ValidationException::class);
        $this->stock()->returnAnggota($detail, 2, true, 'Retur dua');
    }

    public function test_supplier_return_reduces_batch_and_records_credit_note(): void
    {
        $product = $this->product(5);
        $batch = $product->batches()->firstOrFail();

        $return = $this->stock()->returnSupplier($batch, 2, 'Kedaluwarsa', 'tidak_layak', 'CN-001');

        $this->assertSame('supplier', $return->type);
        $this->assertSame('CN-001', $return->credit_note_ref);
        $this->assertSame(3, (int) $batch->fresh()->qty_remaining);
        $this->assertSame(3, (int) $product->fresh()->quantity_in_stock);
        $this->assertDatabaseHas('stock_movements', ['type' => 'retur_supplier', 'qty' => -2]);
    }

    public function test_product_update_rejects_negative_prices(): void
    {
        $admin = $this->user('admin');
        $product = $this->product(10);

        $this->actingAs($admin)->put(route('products.update', $product->product_id), [
            'product_name' => $product->product_name,
            'category_id' => $product->category_id,
            'harga_beli' => -1000,
            'harga_jual' => -2000,
            'has_expiry' => 0,
            'expiry_warning_days' => 30,
        ])->assertSessionHasErrors(['harga_beli', 'harga_jual']);

        $this->assertSame(8000.0, (float) $product->fresh()->harga_beli);
        $this->assertSame(10000.0, (float) $product->fresh()->harga_jual);
    }

    public function test_kasir_cannot_change_product_master_or_price(): void
    {
        $kasir = $this->user('kasir');
        $product = $this->product(10);

        $this->actingAs($kasir)->put(route('products.update', $product->product_id), [
            'product_name' => 'Harga Baru',
            'category_id' => $product->category_id,
            'harga_beli' => 1,
            'harga_jual' => 2,
        ])->assertForbidden();

        $this->actingAs($kasir)->patch(route('products.nonaktifkan', $product->product_id))->assertForbidden();

        $this->assertSame($product->product_name, $product->fresh()->product_name);
        $this->assertSame(10000.0, (float) $product->fresh()->harga_jual);
    }

    public function test_product_page_hides_admin_controls_from_kasir(): void
    {
        $kasir = $this->user('kasir');
        $this->product(5);

        $this->actingAs($kasir)->get(route('products.index'))
            ->assertOk()
            ->assertDontSee('Tambah Produk')
            ->assertDontSee('Tambah Kategori')
            ->assertDontSee('Edit Produk')
            ->assertDontSee('Simpan Produk')
            ->assertSee('Penerimaan Stok');
    }

    public function test_kasir_cannot_cancel_a_return(): void
    {
        $kasir = $this->user('kasir');
        $product = $this->product(10);
        $this->sale($kasir, $product, 2)->assertOk();
        $detail = OrderDetail::firstOrFail();
        $return = $this->stock()->returnAnggota($detail, 1, true, 'Salah input');

        $this->actingAs($kasir)->post(route('retur.batalkan', $return), ['reason' => 'x'])
            ->assertForbidden();

        $this->assertNull($return->fresh()->cancelled_at);
    }

    public function test_product_edit_cannot_change_stock_directly(): void
    {
        $admin = $this->user('admin');
        $product = $this->product(10);

        $this->actingAs($admin)->put(route('products.update', $product->product_id), [
            'product_name' => 'Nama Baru',
            'category_id' => $product->category_id,
            'quantity_in_stock' => 999,
            'harga_beli' => 8000,
            'harga_jual' => 10000,
            'has_expiry' => 0,
            'expiry_warning_days' => 30,
        ])->assertRedirect();

        $this->assertSame(10, (int) $product->fresh()->quantity_in_stock);
        $this->assertSame('Nama Baru', $product->fresh()->product_name);
    }

    public function test_blank_opname_count_is_not_treated_as_zero(): void
    {
        $admin = $this->user('admin');
        $this->product(5);
        $opname = $this->stock()->startOpname('2026-11', $admin);
        $line = $opname->lines()->firstOrFail();

        $this->stock()->saveCounts($opname, [$line->id => null]);

        $this->assertNull($line->fresh()->counted_qty);
        $this->assertSame(0, $line->fresh()->difference);

        $this->expectException(ValidationException::class);
        $this->stock()->approveOpname($opname, $admin);
    }

    public function test_opname_draft_does_not_change_stock_and_approval_posts_difference(): void
    {
        $kasir = $this->user('kasir');
        $admin = $this->user('admin');
        $product = $this->product(10);
        $batch = $product->batches()->firstOrFail();

        $opname = $this->stock()->startOpname('2026-11', $kasir);
        $line = $opname->lines()->firstOrFail();
        $this->assertSame(10, $line->system_qty);

        $this->stock()->saveCounts($opname, [$line->id => 8]);
        $this->assertSame(10, (int) $product->fresh()->quantity_in_stock);

        $this->actingAs($admin)->post(route('opname.setujui', $opname))->assertRedirect();

        $opname->refresh();
        $this->assertSame('approved', $opname->status);
        $this->assertSame(8, (int) $batch->fresh()->qty_remaining);
        $this->assertSame(8, (int) $product->fresh()->quantity_in_stock);
        $this->assertDatabaseHas('stock_movements', ['type' => 'opname', 'qty' => -2]);
    }

    public function test_opname_uses_the_current_batch_delta_when_stock_moved_after_the_draft(): void
    {
        $kasir = $this->user('kasir');
        $admin = $this->user('admin');
        $product = $this->product(10);
        $batch = $product->batches()->firstOrFail();

        $opname = $this->stock()->startOpname('2026-11', $kasir);
        $line = $opname->lines()->firstOrFail();
        $this->assertSame(10, $line->system_qty);

        $this->sale($kasir, $product, 3)->assertOk();
        $this->assertSame(7, (int) $batch->fresh()->qty_remaining);

        $this->stock()->saveCounts($opname, [$line->id => 7]);
        $this->stock()->approveOpname($opname, $admin);

        $this->assertSame(7, (int) $batch->fresh()->qty_remaining);
        $this->assertSame(7, (int) $product->fresh()->quantity_in_stock);
        $this->assertDatabaseMissing('stock_movements', ['type' => 'opname']);
    }

    public function test_foreign_batch_id_is_rejected_on_return(): void
    {
        $kasir = $this->user('kasir');
        $product = $this->product(10);
        $other = $this->product(5);
        $this->sale($kasir, $product, 1)->assertOk();
        $detail = OrderDetail::firstOrFail();

        try {
            $this->stock()->returnAnggota($detail, 1, true, 'Salah batch', $other->batches()->first()->id);
            $this->fail('Return dengan batch asing seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('batch_id', $exception->errors());
        }
    }

    public function test_return_after_settlement_posts_credit_to_an_open_period(): void
    {
        $kasir = $this->user('kasir');
        $admin = $this->user('admin');
        $anggota = $this->user('anggota');
        $product = $this->product(10);

        $this->sale($kasir, $product, 2, 'Pembayaran Potong Gaji', $anggota)->assertOk();
        $detail = OrderDetail::firstOrFail();

        $this->actingAs($admin)->post(route('tagihan.pelunasan'), [
            'owner_type' => 'anggota',
            'owner_id' => $anggota->user_id,
            'period' => Piutang::periodFor(now()),
            'method' => 'tunai',
        ])->assertRedirect();

        $this->stock()->returnAnggota($detail, 1, true, 'Retur setelah lunas');

        $adjustment = Piutang::where('source_type', 'penyesuaian')->firstOrFail();
        $this->assertSame(-10000.0, (float) $adjustment->amount);
        $this->assertNotSame(Piutang::periodFor(now()), $adjustment->period);
    }

    public function test_one_opname_per_period_is_enforced(): void
    {
        $admin = $this->user('admin');
        $this->product(5);

        $opname = $this->stock()->startOpname('2026-11', $admin);
        $line = $opname->lines()->firstOrFail();
        $this->stock()->saveCounts($opname, [$line->id => 5]);
        $this->stock()->approveOpname($opname, $admin);

        $this->expectException(ValidationException::class);
        $this->stock()->startOpname('2026-11', $admin);
    }

    public function test_kasir_cannot_approve_an_opname(): void
    {
        $kasir = $this->user('kasir');
        $this->product(5);
        $opname = $this->stock()->startOpname('2026-11', $kasir);
        $line = $opname->lines()->firstOrFail();
        $this->stock()->saveCounts($opname, [$line->id => 5]);

        $this->actingAs($kasir)->post(route('opname.setujui', $opname))->assertForbidden();
        $this->assertSame('draft', $opname->fresh()->status);
    }

    public function test_opname_approval_requires_every_line_to_be_counted(): void
    {
        $admin = $this->user('admin');
        $this->product(5);
        $opname = $this->stock()->startOpname('2026-11', $admin);

        $this->expectException(ValidationException::class);
        $this->stock()->approveOpname($opname, $admin);
    }

    public function test_rekap_bulan_lampau_memakai_pergerakan_sampai_akhir_bulan(): void
    {
        $stock = $this->stock();
        $product = $this->product(0);

        $stock->receive($product, 10, 8000, null, null, null, null, \Illuminate\Support\Carbon::parse('2026-10-05 09:00:00'));
        $stock->consume($product, 4, 'test', 0, \Illuminate\Support\Carbon::parse('2026-11-05 09:00:00'));

        $oktober = $this->stokReport()->bulanan(10, 2026);
        $line = collect($oktober['per_product'])->firstWhere('product.product_id', $product->product_id);

        $this->assertSame(0, $line['opening_qty']);
        $this->assertSame(10, $line['masuk_qty']);
        $this->assertSame(0, $line['keluar_qty']);
        $this->assertSame(10, $line['akhir_qty']);
        $this->assertSame(80000.0, $line['akhir_value']);

        $this->actingAs($this->user('admin'))
            ->get(route('persediaan.rekap', ['bulan' => '2026-10']))
            ->assertOk()
            ->assertSee($product->product_name);
    }

    public function test_sisa_batch_dan_kedaluwarsa_memakai_tanggal_laporan(): void
    {
        $stock = $this->stock();
        $product = $this->product(0, 8000, 10000);
        $product->update(['has_expiry' => true, 'expiry_warning_days' => 30]);

        $batch = $stock->receive($product, 5, 8000, '2026-11-10', null, null, null, \Illuminate\Support\Carbon::parse('2026-10-01 09:00:00'));
        $stock->consume($product, 5, 'test', 0, \Illuminate\Support\Carbon::parse('2026-11-15 09:00:00'));

        $oktober = $this->stokReport()->bulanan(10, 2026);
        $row = collect($oktober['kedaluwarsa'])->firstWhere('batch.id', $batch->id);
        $this->assertNotNull($row, 'Batch masih punya sisa pada akhir Oktober.');
        $this->assertSame(5, $row['remaining']);

        $november = $this->stokReport()->bulanan(11, 2026);
        $this->assertNull(collect($november['kedaluwarsa'])->firstWhere('batch.id', $batch->id));
    }

    public function test_opname_disetujui_dapat_diekspor_dan_dicetak(): void
    {
        $admin = $this->user('admin');
        $this->product(5);
        $opname = $this->stock()->startOpname('2026-11', $admin);
        $line = $opname->lines()->firstOrFail();
        $this->stock()->saveCounts($opname, [$line->id => 5]);
        $this->stock()->approveOpname($opname, $admin);

        $export = $this->actingAs($admin)->get(route('opname.export', $opname));
        $export->assertOk();
        $this->assertStringStartsWith('PK', $export->streamedContent());

        $this->actingAs($admin)->get(route('opname.cetak', $opname))
            ->assertOk()
            ->assertSee('Hasil Opname');
    }

    public function test_opname_draft_cannot_be_exported_or_printed(): void
    {
        $admin = $this->user('admin');
        $kasir = $this->user('kasir');
        $this->product(5);
        $opname = $this->stock()->startOpname('2026-11', $kasir);

        $this->actingAs($admin)->get(route('opname.export', $opname))->assertForbidden();
        $this->actingAs($admin)->get(route('opname.cetak', $opname))->assertForbidden();
        $this->actingAs($kasir)->get(route('opname.export', $opname))->assertForbidden();
    }

    private function stokReport(): \App\Services\InventoryReportService
    {
        return app(\App\Services\InventoryReportService::class);
    }

    public function test_daily_and_monthly_reports_include_stock_figures_and_export(): void
    {
        $kasir = $this->user('kasir');
        $admin = $this->user('admin');
        $product = $this->product(5);

        $this->sale($kasir, $product, 2)->assertOk();

        $this->actingAs($admin)->get(route('persediaan.harian', ['tanggal' => now()->toDateString()]))
            ->assertOk()
            ->assertSee('Laporan Persediaan Harian')
            ->assertSee('Laba (HPP dibekukan)');

        $this->actingAs($admin)->get(route('persediaan.rekap', ['bulan' => now()->format('Y-m')]))
            ->assertOk()
            ->assertSee('Rekap Persediaan')
            ->assertSee($product->product_name);

        $response = $this->actingAs($admin)->get(route('persediaan.export', ['bulan' => now()->format('Y-m')]));
        $response->assertOk();
        $this->assertStringStartsWith('PK', $response->streamedContent());
    }

    public function test_return_is_appended_to_tagihan_without_editing_original_rows(): void
    {
        $kasir = $this->user('kasir');
        $anggota = $this->user('anggota');
        $product = $this->product(10);
        $this->sale($kasir, $product, 2, 'Pembayaran Potong Gaji', $anggota)->assertOk();

        $original = Piutang::where('source_type', 'pembelian')->firstOrFail();
        $detail = OrderDetail::firstOrFail();
        $this->stock()->returnAnggota($detail, 1, true, 'Koreksi');

        $original->refresh();
        $this->assertSame(20000.0, (float) $original->amount);
        $this->assertSame('pembelian', $original->source_type);
        $this->assertSame(2, Piutang::count());
    }

    public function test_admin_can_cancel_a_return_and_reverse_stock(): void
    {
        $kasir = $this->user('kasir');
        $admin = $this->user('admin');
        $product = $this->product(10);
        $this->sale($kasir, $product, 2)->assertOk();
        $detail = OrderDetail::firstOrFail();
        $return = $this->stock()->returnAnggota($detail, 1, true, 'Salah input');

        $this->actingAs($admin)->post(route('retur.batalkan', $return), ['reason' => 'Salah input'])
            ->assertRedirect();

        $this->assertNotNull($return->fresh()->cancelled_at);
        $this->assertSame(8, (int) $product->fresh()->quantity_in_stock);
        $this->assertDatabaseHas('kas_transaksi', ['arah' => 'masuk', 'source_type' => 'retur_batal', 'amount' => 10000]);
    }
}
