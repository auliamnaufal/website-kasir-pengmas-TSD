<?php

namespace Tests\Feature;

use App\Models\Bagian;
use App\Models\Category;
use App\Models\Order;
use App\Models\Piutang;
use App\Models\Product;
use App\Models\TagihanPelunasan;
use App\Models\User;
use App\Services\TagihanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class TagihanTest extends TestCase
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

    private function bagian(string $nama = 'Umum', bool $active = true): Bagian
    {
        return Bagian::create(['nama' => $nama.' '.uniqid(), 'is_active' => $active]);
    }

    private function product(int $price = 25000, int $stock = 10): Product
    {
        $category = Category::create(['category_name' => 'Sembako '.uniqid()]);

        return Product::create([
            'product_name' => 'Beras '.uniqid(),
            'category_id' => $category->category_id,
            'quantity_in_stock' => $stock,
            'harga_beli' => $price - 1000,
            'harga_jual' => $price,
        ]);
    }

    private function piutang(array $attributes): Piutang
    {
        return Piutang::create(array_merge([
            'source_type' => 'pembelian',
            'source_id' => 1,
            'amount' => 100000,
            'status' => 'belum_lunas',
            'period' => Piutang::periodFor(now()),
        ], $attributes));
    }

    private function potongGajiBagian(User $kasir, Bagian $bagian, Product $product, ?User $peminta = null)
    {
        $peminta ??= $this->user('anggota', [
            'name' => 'Kepala Bagian',
            'bagian_id' => $bagian->id,
        ]);

        return $this->actingAs($kasir)->postJson(route('kasir.prosespembayaran'), [
            'payment_method' => 'Pembayaran Potong Gaji',
            'owner_type' => 'bagian',
            'bagian_id' => $bagian->id,
            'peminta_user_id' => $peminta->user_id,
            'products' => [['id' => $product->product_id, 'quantity' => 2]],
        ]);
    }

    public function test_bagian_owner_charges_the_bagian_and_requires_requester(): void
    {
        $kasir = $this->user('kasir');
        $bagian = $this->bagian();
        $product = $this->product();

        $response = $this->potongGajiBagian($kasir, $bagian, $product);

        $response->assertOk();
        $response->assertJsonPath('receipt.owner_label', $bagian->nama);
        $response->assertJsonPath('receipt.peminta_label', 'Kepala Bagian');

        $order = Order::first();
        $peminta = User::where('name', 'Kepala Bagian')->firstOrFail();
        $this->assertNull($order->user_id);
        $this->assertSame('Kepala Bagian', $order->diminta_oleh);
        $this->assertSame($peminta->user_id, $order->peminta_user_id);
        $this->assertSame($peminta->user_id, $order->pembeli_user_id);

        $this->assertDatabaseHas('piutang', [
            'user_id' => null,
            'bagian_id' => $bagian->id,
            'source_type' => 'pembelian',
            'amount' => 50000,
            'status' => 'belum_lunas',
        ]);
    }

    public function test_bagian_owner_without_requester_is_rejected(): void
    {
        $kasir = $this->user('kasir');
        $bagian = $this->bagian();
        $product = $this->product();

        $this->actingAs($kasir)->postJson(route('kasir.prosespembayaran'), [
            'payment_method' => 'Pembayaran Potong Gaji',
            'owner_type' => 'bagian',
            'bagian_id' => $bagian->id,
            'products' => [['id' => $product->product_id, 'quantity' => 2]],
        ])->assertStatus(422)->assertJsonValidationErrors('peminta_user_id');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('piutang', 0);
    }

    public function test_requester_from_another_bagian_is_rejected(): void
    {
        $kasir = $this->user('kasir');
        $bagian = $this->bagian('Perkantoran');
        $lain = $this->bagian('Gudang');
        $peminta = $this->user('anggota', ['name' => 'Peminta Salah', 'bagian_id' => $lain->id]);
        $product = $this->product();

        $this->actingAs($kasir)->postJson(route('kasir.prosespembayaran'), [
            'payment_method' => 'Pembayaran Potong Gaji',
            'owner_type' => 'bagian',
            'bagian_id' => $bagian->id,
            'peminta_user_id' => $peminta->user_id,
            'products' => [['id' => $product->product_id, 'quantity' => 1]],
        ])->assertStatus(422)->assertJsonValidationErrors('peminta_user_id');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('piutang', 0);
    }

    public function test_inactive_bagian_cannot_be_charged(): void
    {
        $kasir = $this->user('kasir');
        $bagian = $this->bagian('Nonaktif', false);
        $product = $this->product();

        $this->potongGajiBagian($kasir, $bagian, $product)
            ->assertStatus(422)
            ->assertJsonValidationErrors('bagian_id');

        $this->assertDatabaseCount('piutang', 0);
    }

    public function test_anggota_owner_still_charges_the_member(): void
    {
        $kasir = $this->user('kasir');
        $anggota = $this->user('anggota');
        $product = $this->product();

        $this->actingAs($kasir)->postJson(route('kasir.prosespembayaran'), [
            'payment_method' => 'Pembayaran Potong Gaji',
            'owner_type' => 'anggota',
            'user_id' => $anggota->user_id,
            'products' => [['id' => $product->product_id, 'quantity' => 1]],
        ])->assertOk();

        $this->assertDatabaseHas('piutang', [
            'user_id' => $anggota->user_id,
            'bagian_id' => null,
            'amount' => 25000,
        ]);
    }

    public function test_pelunasan_settles_every_pending_row_of_the_owner_period(): void
    {
        $admin = $this->user('admin');
        $anggota = $this->user('anggota');
        $lain = $this->user('anggota');
        $periode = Piutang::periodFor(now());

        $satu = $this->piutang(['user_id' => $anggota->user_id, 'amount' => 60000]);
        $dua = $this->piutang(['user_id' => $anggota->user_id, 'amount' => 40000]);
        $periodeLain = $this->piutang([
            'user_id' => $anggota->user_id,
            'amount' => 90000,
            'period' => '2030-01',
        ]);
        $milikLain = $this->piutang(['user_id' => $lain->user_id, 'amount' => 70000]);

        $this->actingAs($admin)->post(route('tagihan.pelunasan'), [
            'owner_type' => 'anggota',
            'owner_id' => $anggota->user_id,
            'period' => $periode,
            'method' => 'tunai',
            'paid_at' => '2026-11-20',
            'note' => 'Lunas tunai',
        ])->assertRedirect();

        $pelunasan = TagihanPelunasan::firstOrFail();
        $this->assertSame(100000.0, $pelunasan->amount);
        $this->assertSame('tunai', $pelunasan->method);

        foreach ([$satu, $dua] as $row) {
            $row->refresh();
            $this->assertSame('lunas', $row->status);
            $this->assertSame($pelunasan->id, $row->pelunasan_id);
            $this->assertSame($admin->user_id, $row->settled_by);
        }

        $this->assertSame('belum_lunas', $periodeLain->fresh()->status);
        $this->assertSame('belum_lunas', $milikLain->fresh()->status);

        $this->assertDatabaseHas('kas_transaksi', [
            'arah' => 'masuk',
            'amount' => 100000,
            'source_type' => 'tagihan_pelunasan',
            'source_id' => $pelunasan->id,
        ]);
    }

    public function test_transfer_settlement_does_not_touch_cash(): void
    {
        $admin = $this->user('admin');
        $anggota = $this->user('anggota');
        $this->piutang(['user_id' => $anggota->user_id]);

        $this->actingAs($admin)->post(route('tagihan.pelunasan'), [
            'owner_type' => 'anggota',
            'owner_id' => $anggota->user_id,
            'period' => Piutang::periodFor(now()),
            'method' => 'transfer',
        ])->assertRedirect();

        $this->assertDatabaseCount('kas_transaksi', 0);
        $this->assertDatabaseCount('tagihan_pelunasan', 1);
    }

    public function test_duplicate_settlement_for_the_same_owner_and_period_is_rejected(): void
    {
        $admin = $this->user('admin');
        $anggota = $this->user('anggota');
        $this->piutang(['user_id' => $anggota->user_id]);

        $payload = [
            'owner_type' => 'anggota',
            'owner_id' => $anggota->user_id,
            'period' => Piutang::periodFor(now()),
            'method' => 'tunai',
        ];

        $this->actingAs($admin)->post(route('tagihan.pelunasan'), $payload)->assertRedirect();

        $this->piutang(['user_id' => $anggota->user_id, 'amount' => 5000]);

        $this->actingAs($admin)->post(route('tagihan.pelunasan'), $payload)
            ->assertSessionHasErrors('period');

        $this->assertDatabaseCount('tagihan_pelunasan', 1);
    }

    public function test_penyesuaian_is_admin_only_and_may_be_negative(): void
    {
        $kasir = $this->user('kasir');
        $admin = $this->user('admin');
        $anggota = $this->user('anggota');
        $original = $this->piutang(['user_id' => $anggota->user_id]);

        $payload = [
            'owner_type' => 'anggota',
            'owner_id' => $anggota->user_id,
            'period' => Piutang::periodFor(now()),
            'amount' => -25000,
            'keterangan' => 'Koreksi salah input',
        ];

        $this->actingAs($kasir)->post(route('tagihan.penyesuaian'), $payload)->assertForbidden();

        $this->actingAs($admin)->post(route('tagihan.penyesuaian'), $payload)->assertRedirect();

        $this->assertDatabaseHas('piutang', [
            'user_id' => $anggota->user_id,
            'source_type' => 'penyesuaian',
            'amount' => -25000,
            'keterangan' => 'Koreksi salah input',
        ]);

        $original->refresh();
        $this->assertSame(100000.0, (float) $original->amount);
        $this->assertSame('pembelian', $original->source_type);
    }

    public function test_report_groups_and_filters_by_owner_and_status(): void
    {
        $admin = $this->user('admin', ['name' => 'Admin Laporan']);
        $anggota = $this->user('anggota', ['name' => 'Budi Anggota', 'nomor_anggota' => 'ANG99999']);
        $bagian = $this->bagian('Gudang');

        $this->piutang(['user_id' => $anggota->user_id, 'amount' => 30000]);
        $this->piutang(['user_id' => $anggota->user_id, 'amount' => 20000, 'status' => 'lunas', 'settled_at' => now()]);
        $this->piutang(['bagian_id' => $bagian->id, 'amount' => 70000]);

        $this->actingAs($admin)->get(route('tagihan.index', ['owner_type' => 'anggota', 'owner_id' => $anggota->user_id]))
            ->assertOk()
            ->assertSee('Budi Anggota')
            ->assertSee('ANG99999')
            ->assertSee('Rp 50.000')
            ->assertDontSee('Rp 70.000');

        $this->actingAs($admin)->get(route('tagihan.index', ['status' => 'lunas']))
            ->assertOk()
            ->assertSee('Budi Anggota')
            ->assertSee('Rp 20.000')
            ->assertDontSee('Rp 70.000');
    }

    public function test_report_exports_xlsx_for_the_current_filters(): void
    {
        $admin = $this->user('admin');
        $anggota = $this->user('anggota', ['name' => 'Ekspor Anggota']);
        $this->piutang(['user_id' => $anggota->user_id, 'amount' => 45000]);

        $response = $this->actingAs($admin)->get(route('tagihan.export', ['period' => Piutang::periodFor(now())]));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringStartsWith('PK', $response->streamedContent());
    }

    public function test_potong_gaji_settlement_marks_lunas_without_cash(): void
    {
        $admin = $this->user('admin');
        $anggota = $this->user('anggota');
        $this->piutang(['user_id' => $anggota->user_id, 'amount' => 50000]);
        $periode = Piutang::periodFor(now());

        $this->actingAs($admin)->post(route('tagihan.pelunasan'), [
            'owner_type' => 'anggota',
            'owner_id' => $anggota->user_id,
            'period' => $periode,
            'method' => 'potong_gaji',
        ])->assertRedirect();

        $this->assertDatabaseCount('tagihan_pelunasan', 1);
        $this->assertDatabaseHas('tagihan_pelunasan', ['method' => 'potong_gaji']);
        $this->assertDatabaseHas('piutang', ['user_id' => $anggota->user_id, 'status' => 'lunas']);
        $this->assertDatabaseCount('kas_transaksi', 0);
    }

    public function test_printed_office_tagihan_lists_requester_and_signature_blocks(): void
    {
        $kasir = $this->user('kasir', ['name' => 'Kasir Satu']);
        $bagian = $this->bagian('Perkantoran');
        $peminta = $this->user('anggota', ['name' => 'Siti Peminta', 'bagian_id' => $bagian->id]);
        $product = $this->product(15000);

        $this->potongGajiBagian($kasir, $bagian, $product, $peminta)->assertOk();

        $this->actingAs($kasir)->get(route('tagihan.cetak', [
            'owner_type' => 'bagian',
            'owner_id' => $bagian->id,
            'period' => Piutang::periodForOwner('bagian', now()),
        ]))
            ->assertOk()
            ->assertSee('BIAYA FOTOCOPY DAN PERMINTAAN BARANG')
            ->assertSee('Fotocopy')
            ->assertSee('Barang Konsumsi')
            ->assertSee('ATK, Materai, Prangko, dll')
            ->assertSee('Siti Peminta')
            ->assertSee('Kepala Bagian')
            ->assertSee($product->product_name);
    }

    public function test_export_detail_sheet_honours_bagian_and_period_filters(): void
    {
        $admin = $this->user('admin');
        $bagian = $this->bagian('Perkantoran');
        $lain = $this->bagian('Gudang');
        $periode = Piutang::periodFor(now());
        $this->piutang(['bagian_id' => $bagian->id, 'amount' => 30000, 'keterangan' => 'Baris Bagian']);
        $this->piutang(['bagian_id' => $lain->id, 'amount' => 70000, 'keterangan' => 'Baris Gudang']);

        $response = $this->actingAs($admin)->get(route('tagihan.export', [
            'owner_type' => 'bagian',
            'owner_id' => $bagian->id,
            'period' => $periode,
        ]));
        $response->assertOk();

        $path = tempnam(sys_get_temp_dir(), 'tagihan').'.xlsx';
        file_put_contents($path, $response->streamedContent());
        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);

        $this->assertNotNull($spreadsheet->getSheetByName('Rincian'));
        $rincian = $spreadsheet->getSheetByName('Rincian');
        $this->assertSame('Baris Bagian', $rincian->getCell('G2')->getValue());
        $this->assertNull($rincian->getCell('G3')->getValue());

        @unlink($path);
    }

    public function test_detail_shows_items_cashier_and_requester(): void
    {
        $kasir = $this->user('kasir', ['name' => 'Kasir Satu']);
        $bagian = $this->bagian('Perkantoran');
        $product = $this->product(15000);

        $this->potongGajiBagian($kasir, $bagian, $product)->assertOk();

        $this->actingAs($kasir)->get(route('tagihan.detail', [
            'owner_type' => 'bagian',
            'owner_id' => $bagian->id,
            'period' => Piutang::periodForOwner('bagian', now()),
        ]))
            ->assertOk()
            ->assertSee('BIAYA FOTOCOPY DAN PERMINTAAN BARANG')
            ->assertSee('ATK, Materai, Prangko, dll')
            ->assertSee($product->product_name)
            ->assertSee('Kepala Bagian')
            ->assertSee('30.000');
    }

    public function test_office_tagihan_detail_and_cetak_show_adjustments_and_match_total(): void
    {
        $admin = $this->user('admin');
        $bagian = $this->bagian('Perkantoran');
        $product = $this->product(15000);
        $period = Piutang::periodForOwner('bagian', now());

        $this->potongGajiBagian($admin, $bagian, $product)->assertOk();
        $this->piutang([
            'bagian_id' => $bagian->id,
            'source_type' => 'penyesuaian',
            'source_id' => 0,
            'amount' => -5000,
            'keterangan' => 'Potongan koreksi kantor',
            'period' => $period,
        ]);

        foreach (['tagihan.detail', 'tagihan.cetak'] as $routeName) {
            $this->actingAs($admin)->get(route($routeName, [
                'owner_type' => 'bagian',
                'owner_id' => $bagian->id,
                'period' => $period,
            ]))
                ->assertOk()
                ->assertSee('BIAYA FOTOCOPY DAN PERMINTAAN BARANG')
                ->assertSee('Penyesuaian / Koreksi')
                ->assertSee('Potongan koreksi kantor')
                ->assertSee('25.000');
        }
    }

    public function test_member_role_cannot_open_admin_tagihan_pages(): void
    {
        $anggota = $this->user('anggota');

        $this->actingAs($anggota)->get(route('tagihan.index'))->assertForbidden();
        $this->actingAs($anggota)->get(route('tagihan.detail', [
            'owner_type' => 'anggota',
            'owner_id' => $anggota->user_id,
            'period' => Piutang::periodFor(now()),
        ]))->assertForbidden();
    }

    public function test_cash_sale_records_cash_in_but_qris_and_potong_gaji_do_not(): void
    {
        $kasir = $this->user('kasir');
        $anggota = $this->user('anggota');
        $product = $this->product(10000, 50);

        $this->actingAs($kasir)->postJson(route('kasir.prosespembayaran'), [
            'payment_method' => 'Pembayaran Tunai',
            'products' => [['id' => $product->product_id, 'quantity' => 1]],
        ])->assertOk();

        $this->assertDatabaseCount('kas_transaksi', 1);
        $this->assertDatabaseHas('kas_transaksi', ['arah' => 'masuk', 'amount' => 10000, 'source_type' => 'penjualan']);

        $this->actingAs($kasir)->postJson(route('kasir.prosespembayaran'), [
            'payment_method' => 'Pembayaran QRIS',
            'products' => [['id' => $product->product_id, 'quantity' => 1]],
        ])->assertOk();

        $this->actingAs($kasir)->postJson(route('kasir.prosespembayaran'), [
            'payment_method' => 'Pembayaran Potong Gaji',
            'owner_type' => 'anggota',
            'user_id' => $anggota->user_id,
            'products' => [['id' => $product->product_id, 'quantity' => 1]],
        ])->assertOk();

        $this->assertDatabaseCount('kas_transaksi', 1);
    }

    public function test_piutang_must_have_exactly_one_owner(): void
    {
        $anggota = $this->user('anggota');
        $bagian = $this->bagian();

        $this->expectException(InvalidArgumentException::class);

        Piutang::create([
            'user_id' => $anggota->user_id,
            'bagian_id' => $bagian->id,
            'source_type' => 'pembelian',
            'source_id' => 1,
            'amount' => 1000,
            'status' => 'belum_lunas',
            'period' => '2026-11',
        ]);
    }

    public function test_piutang_without_any_owner_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Piutang::create([
            'source_type' => 'pembelian',
            'source_id' => 1,
            'amount' => 1000,
            'status' => 'belum_lunas',
            'period' => '2026-11',
        ]);
    }

    public function test_anggota_sees_only_their_own_tagihan(): void
    {
        $saya = $this->user('anggota', ['name' => 'Saya Sendiri']);
        $lain = $this->user('anggota', ['name' => 'Orang Lain']);
        $bagian = $this->bagian('Kantor');
        $period = Piutang::periodFor(now());

        $this->piutang(['user_id' => $saya->user_id, 'amount' => 15000, 'period' => $period]);
        $this->piutang(['user_id' => $lain->user_id, 'amount' => 99000, 'period' => $period]);
        $this->piutang(['bagian_id' => $bagian->id, 'amount' => 77000, 'period' => $period]);

        $response = $this->actingAs($saya)->get(route('tagihan-saya'));

        $response->assertOk();
        $response->assertSee('15.000');
        $response->assertDontSee('99.000');
        $response->assertDontSee('77.000');
    }

    public function test_anggota_cannot_open_a_period_without_their_own_tagihan(): void
    {
        $saya = $this->user('anggota');
        $lain = $this->user('anggota');
        $this->piutang(['user_id' => $lain->user_id, 'period' => '2026-10']);

        $this->actingAs($saya)->get(route('tagihan-saya.show', '2026-10'))->assertNotFound();
    }

    public function test_anggota_period_detail_shows_their_rows(): void
    {
        $saya = $this->user('anggota');
        $this->piutang(['user_id' => $saya->user_id, 'amount' => 42000, 'period' => '2026-10']);

        $this->actingAs($saya)->get(route('tagihan-saya.show', '2026-10'))
            ->assertOk()
            ->assertSee('42.000');
    }

    public function test_tagihan_service_rejects_negative_total(): void
    {
        $admin = $this->user('admin');
        $anggota = $this->user('anggota');

        $this->piutang(['user_id' => $anggota->user_id, 'amount' => 10000]);
        $this->piutang([
            'user_id' => $anggota->user_id,
            'source_type' => 'penyesuaian',
            'amount' => -20000,
        ]);

        $this->expectException(\Illuminate\Validation\ValidationException::class);

        app(TagihanService::class)->lunasi(
            $admin,
            'anggota',
            $anggota->user_id,
            Piutang::periodFor(now()),
            'tunai',
        );
    }
}
