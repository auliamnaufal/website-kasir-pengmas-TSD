<?php

namespace Tests\Feature;

use App\Models\Category;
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
}
