<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductBarcodeTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::create([
            'nomor_anggota' => strtoupper($role).uniqid(),
            'name' => ucfirst($role),
            'password' => bcrypt('password'),
            'role' => $role,
            'must_change_password' => false,
        ]);
    }

    private function product(string $name, ?string $barcode, bool $active = true): Product
    {
        $category = Category::firstOrCreate(['category_name' => 'Sembako']);

        return Product::create([
            'product_name' => $name,
            'barcode' => $barcode,
            'category_id' => $category->category_id,
            'quantity_in_stock' => 5,
            'harga_beli' => 1000,
            'harga_jual' => 2000,
            'is_active' => $active,
        ]);
    }

    public function test_kasir_search_finds_product_by_barcode_number_exact_match_first(): void
    {
        $this->product('Teh Botol', '8991234567890');
        $this->product('Kopi', '89912345678901'); // barcode lain yang memuat angka scan

        $result = $this->actingAs($this->user('kasir'))
            ->getJson(route('kasir.search', ['query' => '8991234567890']))
            ->assertOk()
            ->json();

        $this->assertSame('Teh Botol', $result[0]['product_name']);
        $this->assertSame('8991234567890', $result[0]['barcode']);
    }

    public function test_inactive_product_is_not_found_by_barcode(): void
    {
        $this->product('Lama', '1112223334445', false);

        $this->actingAs($this->user('kasir'))
            ->getJson(route('kasir.search', ['query' => '1112223334445']))
            ->assertOk()
            ->assertJsonCount(0);
    }

    public function test_admin_registers_and_edits_barcode_and_duplicates_are_rejected(): void
    {
        $admin = $this->user('admin');
        $category = Category::create(['category_name' => 'Minuman']);

        $this->actingAs($admin)->post(route('products.store'), [
            'product_name' => 'Susu',
            'barcode' => '  7771110002223 ',
            'category_id' => $category->category_id,
            'quantity_in_stock' => 3,
            'harga_beli' => 4000,
            'harga_jual' => 5000,
        ])->assertRedirect(route('products.index'));

        $this->assertDatabaseHas('products', ['product_name' => 'Susu', 'barcode' => '7771110002223']);

        $this->actingAs($admin)->from(route('products.index'))->post(route('products.store'), [
            'product_name' => 'Susu Lain',
            'barcode' => '7771110002223',
            'category_id' => $category->category_id,
            'quantity_in_stock' => 3,
            'harga_beli' => 4000,
            'harga_jual' => 5000,
        ])->assertSessionHasErrors('barcode');

        $susu = Product::where('product_name', 'Susu')->first();

        // Menyimpan ulang produk yang sama dengan barcode yang sama tidak dianggap duplikat.
        $this->actingAs($admin)->put(route('products.update', $susu->product_id), [
            'product_name' => 'Susu',
            'barcode' => '7771110002223',
            'category_id' => $category->category_id,
            'harga_beli' => 4000,
            'harga_jual' => 5500,
        ])->assertSessionHasNoErrors();

        $this->assertSame('7771110002223', $susu->fresh()->barcode);
    }

    public function test_products_without_barcode_do_not_conflict(): void
    {
        $this->product('A', null);
        $this->product('B', null);

        $this->assertSame(2, Product::whereNull('barcode')->count());
    }
}
