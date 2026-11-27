<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductDeactivationTest extends TestCase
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

    private function product(bool $active = true): Product
    {
        $category = Category::create(['category_name' => 'Sembako']);

        return Product::create([
            'product_name' => 'Beras 1kg',
            'category_id' => $category->category_id,
            'quantity_in_stock' => 10,
            'harga_beli' => 9000,
            'harga_jual' => 10000,
            'is_active' => $active,
        ]);
    }

    public function test_admin_deactivates_a_product_instead_of_deleting_it(): void
    {
        $product = $this->product();

        $this->actingAs($this->user('admin'))
            ->patch(route('products.nonaktifkan', $product->product_id))
            ->assertRedirect(route('products.index'));

        $this->assertDatabaseHas('products', [
            'product_id' => $product->product_id,
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'produk.dinonaktifkan',
            'entity_type' => 'products',
            'entity_id' => (string) $product->product_id,
        ]);
    }

    public function test_inactive_product_cannot_be_sold_or_found_in_search(): void
    {
        $product = $this->product(false);
        $kasir = $this->user('kasir');

        $this->actingAs($kasir)->getJson(route('kasir.search', ['query' => 'Beras']))
            ->assertOk()
            ->assertJsonCount(0);

        $this->actingAs($kasir)->postJson(route('kasir.prosespembayaran'), [
            'payment_method' => 'Pembayaran Tunai',
            'products' => [['id' => $product->product_id, 'quantity' => 1, 'price' => 10000]],
        ])->assertStatus(422)->assertJsonValidationErrors('products.0.id');

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_admin_can_reactivate_a_product_from_the_edit_form(): void
    {
        $product = $this->product(false);
        $category = Category::first();

        $this->actingAs($this->user('admin'))->put(route('products.update', $product->product_id), [
            'product_name' => $product->product_name,
            'category_id' => $category->category_id,
            'quantity_in_stock' => 10,
            'harga_beli' => 9000,
            'harga_jual' => 10000,
            'is_active' => '1',
        ])->assertRedirect(route('products.index'));

        $this->assertTrue($product->fresh()->is_active);
    }
}
