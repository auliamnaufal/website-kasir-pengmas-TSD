<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KasirPaymentTest extends TestCase
{
    use RefreshDatabase;

    private function kasir(): User
    {
        return User::create([
            'nomor_anggota' => 'KSR'.uniqid(),
            'name' => 'Kasir',
            'password' => bcrypt('password'),
            'role' => 'kasir',
            'must_change_password' => false,
        ]);
    }

    private function anggota(string $name = 'Anggota'): User
    {
        return User::create([
            'nomor_anggota' => 'ANG'.uniqid(),
            'name' => $name,
            'password' => bcrypt('password'),
            'role' => 'anggota',
        ]);
    }

    private function makeProduct(int $stock = 10, int $price = 15000): Product
    {
        $category = Category::create(['category_name' => 'Sembako']);

        return Product::create([
            'product_name' => 'Beras 1kg',
            'category_id' => $category->category_id,
            'quantity_in_stock' => $stock,
            'harga_beli' => $price - 1000,
            'harga_jual' => $price,
        ]);
    }

    public function test_cash_payment_is_processed_without_selecting_a_member(): void
    {
        $product = $this->makeProduct();

        $response = $this->actingAs($this->kasir())->postJson(route('kasir.prosespembayaran'), [
            'payment_method' => 'Pembayaran Tunai',
            'products' => [
                ['id' => $product->product_id, 'quantity' => 2, 'price' => 15000],
            ],
        ]);

        $response->assertOk();
        $response->assertJson(['success' => true]);

        $this->assertDatabaseHas('payments', [
            'payment_method' => 'cash',
            'payment_amount' => 30000,
        ]);
        $this->assertNull(Order::first()->user_id);
        $this->assertNull(Order::first()->pembeli_user_id);
    }

    public function test_cash_payment_can_record_a_known_member_buyer(): void
    {
        $product = $this->makeProduct();
        $pembeli = $this->anggota('Pembeli Tunai');

        $this->actingAs($this->kasir())->postJson(route('kasir.prosespembayaran'), [
            'payment_method' => 'Pembayaran Tunai',
            'pembeli_user_id' => $pembeli->user_id,
            'products' => [['id' => $product->product_id, 'quantity' => 1]],
        ])->assertOk()->assertJsonPath('receipt.pembeli_label', 'Pembeli Tunai');

        $this->assertSame($pembeli->user_id, Order::first()->pembeli_user_id);
        $this->assertDatabaseCount('piutang', 0);
    }

    public function test_qris_payment_is_stored_as_qris_not_credit_card(): void
    {
        $product = $this->makeProduct();

        $response = $this->actingAs($this->kasir())->postJson(route('kasir.prosespembayaran'), [
            'payment_method' => 'Pembayaran QRIS',
            'products' => [
                ['id' => $product->product_id, 'quantity' => 1, 'price' => 15000],
            ],
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('payments', ['payment_method' => 'qris']);
        $this->assertDatabaseMissing('payments', ['payment_method' => 'credit_card']);
    }

    public function test_potong_gaji_payment_is_rejected_without_a_member(): void
    {
        $product = $this->makeProduct();

        $response = $this->actingAs($this->kasir())->postJson(route('kasir.prosespembayaran'), [
            'payment_method' => 'Pembayaran Potong Gaji',
            'products' => [
                ['id' => $product->product_id, 'quantity' => 1, 'price' => 15000],
            ],
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('owner_type');
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_potong_gaji_payment_succeeds_with_a_member_selected(): void
    {
        $product = $this->makeProduct();
        $anggota = $this->anggota('Karyawan Satu');

        $response = $this->actingAs($this->kasir())->postJson(route('kasir.prosespembayaran'), [
            'payment_method' => 'Pembayaran Potong Gaji',
            'owner_type' => 'anggota',
            'user_id' => $anggota->user_id,
            'products' => [
                ['id' => $product->product_id, 'quantity' => 1, 'price' => 15000],
            ],
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('payments', ['payment_method' => 'potong_gaji']);
        $this->assertSame($anggota->user_id, Order::first()->user_id);
        $this->assertSame($anggota->user_id, Order::first()->pembeli_user_id);
    }
}
