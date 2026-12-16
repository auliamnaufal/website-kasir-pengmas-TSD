<?php

namespace Tests\Feature;

use App\Models\Bagian;
use App\Models\Category;
use App\Models\Piutang;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StrukKasirTest extends TestCase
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

    private function makeProduct(int $price = 15000): Product
    {
        $category = Category::create(['category_name' => 'Sembako']);

        return Product::create([
            'product_name' => 'Beras 1kg',
            'category_id' => $category->category_id,
            'quantity_in_stock' => 10,
            'harga_beli' => $price - 1000,
            'harga_jual' => $price,
        ]);
    }

    public function test_receipt_html_is_rendered_server_side_with_brand_and_totals(): void
    {
        $product = $this->makeProduct();

        $response = $this->actingAs($this->user('kasir'))->postJson(route('kasir.prosespembayaran'), [
            'payment_method' => 'Pembayaran Tunai',
            'products' => [['id' => $product->product_id, 'quantity' => 2]],
        ]);

        $response->assertOk();

        $html = $response->json('receipt.html');
        $this->assertIsString($html);

        $this->assertStringContainsString(config('kasir.nama_toko'), $html);
        $this->assertStringContainsString('Struk Pembayaran', $html);
        $this->assertStringContainsString('Beras 1kg', $html);
        $this->assertStringContainsString('&times;', $html);
        $this->assertStringContainsString('15.000', $html);
        $this->assertStringContainsString('Rp 30.000', $html);
        $this->assertStringContainsString('Tunai', $html);
        $this->assertStringContainsString('size: 80mm auto', $html);
        $this->assertStringContainsString('class="barcode"', $html);
        $this->assertStringNotContainsString('Potong gaji', $html);
        $this->assertStringNotContainsString('Diminta oleh', $html);
    }

    public function test_potong_gaji_receipt_names_the_member_and_period(): void
    {
        $product = $this->makeProduct();
        $anggota = $this->user('anggota', ['name' => 'Karyawan Satu']);

        $response = $this->actingAs($this->user('kasir'))->postJson(route('kasir.prosespembayaran'), [
            'payment_method' => 'Pembayaran Potong Gaji',
            'owner_type' => 'anggota',
            'user_id' => $anggota->user_id,
            'products' => [['id' => $product->product_id, 'quantity' => 1]],
        ]);

        $response->assertOk();

        $html = $response->json('receipt.html');
        $this->assertStringContainsString('Potong Gaji', $html);
        $this->assertStringContainsString('Potong gaji', $html);
        $this->assertStringContainsString('Karyawan Satu', $html);
        $this->assertStringContainsString(Piutang::periodFor(now()), $html);
        $this->assertStringContainsString('Rp 15.000', $html);
    }

    public function test_bagian_receipt_names_the_bagian_and_requester(): void
    {
        $product = $this->makeProduct();
        $bagian = Bagian::create(['nama' => 'Perkantoran Struk', 'is_active' => true]);
        $peminta = $this->user('anggota', ['name' => 'Siti Peminta', 'bagian_id' => $bagian->id]);

        $response = $this->actingAs($this->user('kasir'))->postJson(route('kasir.prosespembayaran'), [
            'payment_method' => 'Pembayaran Potong Gaji',
            'owner_type' => 'bagian',
            'bagian_id' => $bagian->id,
            'peminta_user_id' => $peminta->user_id,
            'products' => [['id' => $product->product_id, 'quantity' => 1]],
        ]);

        $response->assertOk();
        $response->assertJsonPath('receipt.owner_label', 'Perkantoran Struk');
        $response->assertJsonPath('receipt.peminta_label', 'Siti Peminta');

        $html = $response->json('receipt.html');
        $this->assertStringContainsString('Tagihan bagian', $html);
        $this->assertStringContainsString('Perkantoran Struk', $html);
        $this->assertStringContainsString('Diminta oleh', $html);
        $this->assertStringContainsString('Siti Peminta', $html);
        $this->assertStringContainsString(Piutang::periodForOwner('bagian', now()), $html);
    }
}
