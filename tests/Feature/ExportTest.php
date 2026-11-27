<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExportTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create([
            'nomor_anggota' => 'ADM'.uniqid(),
            'name' => 'Admin',
            'password' => bcrypt('password'),
            'role' => 'admin',
            'must_change_password' => false,
        ]);
    }

    public function test_daily_and_monthly_reports_export_xlsx(): void
    {
        $admin = $this->admin();
        $category = Category::create(['category_name' => 'Sembako']);
        Product::create([
            'product_name' => 'Beras',
            'category_id' => $category->category_id,
            'quantity_in_stock' => 10,
            'harga_beli' => 8000,
            'harga_jual' => 10000,
        ]);

        $daily = $this->actingAs($admin)->get(route('admin.dashboard.export', ['tanggal' => now()->toDateString()]));
        $daily->assertOk();
        $this->assertStringStartsWith('PK', $daily->streamedContent());

        $monthly = $this->actingAs($admin)->get(route('admin.monthlyreport.export', ['bulan' => now()->format('Y-m')]));
        $monthly->assertOk();
        $this->assertStringStartsWith('PK', $monthly->streamedContent());

        $stockDaily = $this->actingAs($admin)->get(route('persediaan.harian.export', ['tanggal' => now()->toDateString()]));
        $stockDaily->assertOk();
        $this->assertStringStartsWith('PK', $stockDaily->streamedContent());
    }

    public function test_invalid_report_dates_fall_back_to_today(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('persediaan.harian', ['tanggal' => 'bukan-tanggal']))->assertOk();
        $this->actingAs($admin)->get(route('persediaan.rekap', ['bulan' => 'bukan-bulan']))->assertOk();
    }

    public function test_daily_export_contains_buyer_items_and_cashier(): void
    {
        $admin = $this->admin();
        $kasir = User::create([
            'nomor_anggota' => 'KSR-EXPORT',
            'name' => 'Kasir Satu',
            'password' => bcrypt('password'),
            'role' => 'kasir',
            'must_change_password' => false,
        ]);
        $pembeli = User::create([
            'nomor_anggota' => 'ANG-EXPORT',
            'name' => 'Pembeli Satu',
            'role' => 'anggota',
        ]);
        $category = Category::create(['category_name' => 'Sembako']);
        $product = Product::create([
            'product_name' => 'Beras',
            'category_id' => $category->category_id,
            'quantity_in_stock' => 10,
            'harga_beli' => 8000,
            'harga_jual' => 10000,
        ]);
        $order = Order::create([
            'order_date' => now(),
            'pembeli_user_id' => $pembeli->user_id,
        ]);
        OrderDetail::create([
            'order_id' => $order->order_id,
            'product_id' => $product->product_id,
            'quantity' => 2,
            'unit_price' => 10000,
            'unit_cost' => 8000,
        ]);
        Payment::create([
            'order_id' => $order->order_id,
            'payment_date' => now(),
            'payment_amount' => 20000,
            'payment_method' => 'cash',
            'created_by' => $kasir->user_id,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard.export', [
            'dari' => now()->toDateString(),
            'sampai' => now()->toDateString(),
        ]));
        $response->assertOk();

        $path = tempnam(sys_get_temp_dir(), 'harian').'.xlsx';
        file_put_contents($path, $response->streamedContent());
        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
        $sheet = $spreadsheet->getSheetByName('Transaksi');

        $this->assertSame('Pembeli Satu', $sheet->getCell('C2')->getValue());
        $this->assertSame('Beras', $sheet->getCell('E2')->getValue());
        $this->assertSame('Kasir Satu', $sheet->getCell('I2')->getValue());
        $this->assertSame('cash', $sheet->getCell('J2')->getValue());
        $this->assertSame(20000.0, (float) $sheet->getCell('K2')->getValue());
        $this->assertNotNull($spreadsheet->getSheetByName('Per Kasir'));

        @unlink($path);
    }
}
