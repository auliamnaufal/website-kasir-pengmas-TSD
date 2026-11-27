<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Payment;
use App\Models\Piutang;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PiutangTest extends TestCase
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

    private function makeProduct(int $price): Product
    {
        $category = Category::create(['category_name' => 'Sembako']);

        return Product::create([
            'product_name' => 'Beras 1kg',
            'category_id' => $category->category_id,
            'quantity_in_stock' => 100,
            'harga_beli' => $price - 1000,
            'harga_jual' => $price,
        ]);
    }

    private function anggota(array $overrides = []): User
    {
        return User::create(array_merge([
            'nomor_anggota' => 'ANG'.uniqid(),
            'name' => 'Anggota',
            'password' => bcrypt('password'),
            'role' => 'anggota',
            'is_active' => true,
        ], $overrides));
    }

    private function bayarPotongGaji(User $anggota, int $price, int $qty = 1): \Illuminate\Testing\TestResponse
    {
        $product = $this->makeProduct($price);

        return $this->actingAs($this->kasir())->postJson(route('kasir.prosespembayaran'), [
            'payment_method' => 'Pembayaran Potong Gaji',
            'owner_type' => 'anggota',
            'user_id' => $anggota->user_id,
            'products' => [
                ['id' => $product->product_id, 'quantity' => $qty, 'price' => $price],
            ],
        ]);
    }

    public function test_potong_gaji_records_the_piutang_against_the_member(): void
    {
        $anggota = $this->anggota();

        $response = $this->bayarPotongGaji($anggota, 100000);

        $response->assertOk();
        $this->assertDatabaseHas('piutang', [
            'user_id' => $anggota->user_id,
            'source_type' => 'pembelian',
            'source_id' => Payment::first()->payment_id,
            'amount' => 100000,
            'status' => 'belum_lunas',
            'period' => Piutang::periodFor(now()),
        ]);
        $this->assertNotNull(Piutang::first()->created_by);
    }

    public function test_an_inactive_member_cannot_be_charged(): void
    {
        $anggota = $this->anggota(['is_active' => false]);

        $response = $this->bayarPotongGaji($anggota, 100000);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('user_id');
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('piutang', 0);
    }

    public function test_existing_piutang_no_longer_blocks_a_new_potong_gaji_sale(): void
    {
        $anggota = $this->anggota();

        Piutang::create([
            'user_id' => $anggota->user_id,
            'source_type' => 'pembelian',
            'source_id' => 1,
            'amount' => 450000,
            'status' => 'belum_lunas',
            'period' => Piutang::periodFor(now()),
        ]);

        $this->bayarPotongGaji($anggota, 100000)->assertOk();
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_member_role_cannot_process_a_sale(): void
    {
        $product = $this->makeProduct(100000);

        $this->actingAs($this->anggota())->postJson(route('kasir.prosespembayaran'), [
            'payment_method' => 'Pembayaran Tunai',
            'products' => [['id' => $product->product_id, 'quantity' => 1, 'price' => 100000]],
        ])->assertForbidden();
    }

    public function test_period_for_a_transaction_on_the_15th_is_the_same_month(): void
    {
        Carbon::setTestNow('2026-10-15 10:00:00');
        $anggota = $this->anggota();

        $this->bayarPotongGaji($anggota, 100000)->assertOk();

        $this->assertDatabaseHas('piutang', ['period' => '2026-10']);

        Carbon::setTestNow();
    }

    public function test_period_for_a_transaction_on_the_16th_rolls_over_to_next_month(): void
    {
        Carbon::setTestNow('2026-10-16 10:00:00');
        $anggota = $this->anggota();

        $this->bayarPotongGaji($anggota, 100000)->assertOk();

        $this->assertDatabaseHas('piutang', ['period' => '2026-11']);

        Carbon::setTestNow();
    }

    public function test_orders_and_payments_record_the_cashier_as_creator(): void
    {
        $anggota = $this->anggota();
        $kasir = $this->kasir();
        $product = $this->makeProduct(50000);

        $this->actingAs($kasir)->postJson(route('kasir.prosespembayaran'), [
            'payment_method' => 'Pembayaran Potong Gaji',
            'owner_type' => 'anggota',
            'user_id' => $anggota->user_id,
            'products' => [['id' => $product->product_id, 'quantity' => 1, 'price' => 50000]],
        ])->assertOk();

        $this->assertDatabaseHas('orders', ['user_id' => $anggota->user_id, 'created_by' => $kasir->user_id]);
        $this->assertDatabaseHas('payments', ['created_by' => $kasir->user_id]);
    }
}
