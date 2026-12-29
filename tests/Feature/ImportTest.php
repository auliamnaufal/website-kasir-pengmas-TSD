<?php

namespace Tests\Feature;

use App\Models\Bagian;
use App\Models\ImportBatch;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ImportTest extends TestCase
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

    private function upload(string $name, string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    private function employeeCsv(string $rows): string
    {
        return "nomor_anggota,nama,peran,bagian,jabatan,phone,email,is_active\n".$rows;
    }

    private function productCsv(string $rows): string
    {
        return "nama_produk,kategori,harga_beli,harga_jual,has_expiry,opening_qty,expiry_date,deskripsi\n".$rows;
    }

    public function test_employee_dry_run_does_not_write_users(): void
    {
        $admin = $this->user('admin');
        $bagian = Bagian::create(['nama' => 'Umum', 'is_active' => true]);

        $response = $this->actingAs($admin)->post(route('import.anggota'), [
            'mode' => 'periksa',
            'file' => $this->upload('karyawan.csv', $this->employeeCsv(
                "IMP001,Siti Aminah,anggota,{$bagian->nama},Staf,08123,siti@example.test,ya\n"
            )),
        ]);

        $response->assertRedirect(route('import.index'));
        $this->assertDatabaseMissing('users', ['nomor_anggota' => 'IMP001']);
        $this->assertDatabaseHas('import_batches', ['type' => 'anggota', 'mode' => 'periksa', 'failed_rows' => 0]);
        $response->assertSessionHas('import_preview');
    }

    public function test_employee_import_issues_anggota_a_temporary_password(): void
    {
        $admin = $this->user('admin');
        $bagian = Bagian::create(['nama' => 'Umum', 'is_active' => true]);

        $this->actingAs($admin)->post(route('import.anggota'), [
            'mode' => 'simpan',
            'file' => $this->upload('karyawan.csv', $this->employeeCsv(
                "IMP002,Budi,anggota,{$bagian->nama},Staf,08123,budi@example.test,ya\n"
            )),
        ])->assertRedirect(route('import.index'));

        $user = User::where('nomor_anggota', 'IMP002')->firstOrFail();
        $this->assertSame('Budi', $user->name);
        $this->assertSame('anggota', $user->role);
        $this->assertTrue($user->must_change_password);
        $this->assertNotNull($user->password);
        $this->assertSame($bagian->id, $user->bagian_id);
        $this->assertNotEmpty(session('import_passwords'));
        $this->assertDatabaseHas('import_batches', ['type' => 'anggota', 'mode' => 'simpan', 'failed_rows' => 0]);
    }

    public function test_importing_a_kasir_row_issues_a_temporary_password(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->post(route('import.anggota'), [
            'mode' => 'simpan',
            'file' => $this->upload('karyawan.csv', $this->employeeCsv("IMP-KSR,Kasir Import,kasir,,,0812,,ya\n")),
        ])->assertRedirect();

        $user = User::where('nomor_anggota', 'IMP-KSR')->firstOrFail();
        $this->assertSame('kasir', $user->role);
        $this->assertNotNull($user->password);
        $this->assertTrue($user->must_change_password);
        $this->assertNotEmpty(session('import_passwords'));
    }

    public function test_dry_run_catches_duplicate_email_inside_the_file(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->post(route('import.anggota'), [
            'mode' => 'periksa',
            'file' => $this->upload('karyawan.csv', $this->employeeCsv(
                "IMP030,Satu,anggota,,,0811,sama@example.test,\n".
                "IMP031,Dua,anggota,,,0812,sama@example.test,\n"
            )),
        ])->assertRedirect();

        $batch = ImportBatch::latest('id')->firstOrFail();
        $this->assertSame(1, $batch->failed_rows);
        $messages = implode(' ', array_column($batch->errors, 'messages')[0] ?? []);
        $this->assertStringContainsString('email duplikat', $messages);
        $this->assertDatabaseMissing('users', ['nomor_anggota' => 'IMP030']);
    }

    public function test_product_import_parses_comma_thousands_separator(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->post(route('import.produk'), [
            'mode' => 'simpan',
            'file' => $this->upload('produk.csv', "nama_produk,kategori,harga_beli,harga_jual,has_expiry,opening_qty,expiry_date,deskripsi\n".
                "\"Kopi Bubuk\",\"Minuman\",\"1,500\",\"2,000\",tidak,0,,\n"),
        ])->assertRedirect();

        $product = Product::where('product_name', 'Kopi Bubuk')->firstOrFail();
        $this->assertSame(1500.0, (float) $product->harga_beli);
        $this->assertSame(2000.0, (float) $product->harga_jual);
    }

    public function test_every_import_is_recorded_in_the_audit_log(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->post(route('import.anggota'), [
            'mode' => 'periksa',
            'file' => $this->upload('karyawan.csv', $this->employeeCsv("IMP040,Audit,anggota,,,0812,,\n")),
        ])->assertRedirect();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'import.dijalankan',
            'entity_type' => 'import_batches',
        ]);
    }

    public function test_karyawan_template_contains_the_bagian_list(): void
    {
        $admin = $this->user('admin');
        Bagian::create(['nama' => 'Umum', 'is_active' => true]);

        $response = $this->actingAs($admin)->get(route('import.template', 'anggota'));
        $response->assertOk();

        $path = tempnam(sys_get_temp_dir(), 'tpl').'.xlsx';
        file_put_contents($path, $response->streamedContent());

        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
        $this->assertSame('Daftar Bagian', $spreadsheet->getSheet(1)->getTitle());
        $this->assertSame('Umum (aktif)', $spreadsheet->getSheet(1)->getCell('A2')->getValue());

        @unlink($path);
    }

    public function test_employee_upsert_does_not_change_existing_password(): void
    {
        $admin = $this->user('admin');
        $existing = User::create([
            'nomor_anggota' => 'IMP003',
            'name' => 'Lama',
            'password' => bcrypt('rahasia-lama'),
            'role' => 'kasir',
            'must_change_password' => false,
        ]);

        $this->actingAs($admin)->post(route('import.anggota'), [
            'mode' => 'simpan',
            'file' => $this->upload('karyawan.csv', $this->employeeCsv("IMP003,Nama Baru,kasir,,,0812,,\n")),
        ])->assertRedirect();

        $existing->refresh();
        $this->assertSame('Nama Baru', $existing->name);
        $this->assertTrue(Hash::check('rahasia-lama', $existing->password));
    }

    public function test_employee_import_is_all_or_nothing_and_reports_errors(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->post(route('import.anggota'), [
            'mode' => 'simpan',
            'file' => $this->upload('karyawan.csv', "nomor_anggota,nama,peran,bagian,jabatan,phone,email,is_active\nIMP010,Valid,anggota,,,,,,\nIMP011,Bagian Salah,anggota,Tidak Ada,,,,,\n"),
        ])->assertRedirect(route('import.index'));

        $this->assertDatabaseMissing('users', ['nomor_anggota' => 'IMP010']);
        $batch = ImportBatch::where('failed_rows', 1)->firstOrFail();
        $response = $this->actingAs($admin)->get(route('import.errors', $batch));
        $response->assertOk();
        $this->assertStringContainsString('Tidak Ada', $response->streamedContent());
    }

    public function test_product_import_creates_category_product_and_opening_batch(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->post(route('import.produk'), [
            'mode' => 'simpan',
            'file' => $this->upload('produk.csv', $this->productCsv(
                "Beras Premium,Sembako,10000,13000,tidak,5,,Beras pilihan\n"
            )),
        ])->assertRedirect(route('import.index'));

        $product = Product::where('product_name', 'Beras Premium')->firstOrFail();
        $this->assertSame(5, (int) $product->quantity_in_stock);
        $this->assertSame(1, $product->batches()->count());
        $this->assertSame(5, (int) $product->batches()->first()->qty_remaining);
        $this->assertDatabaseHas('categories', ['category_name' => 'Sembako']);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $product->product_id, 'type' => 'masuk', 'qty' => 5]);
    }

    public function test_product_upsert_adds_a_new_batch_without_overwriting_stock(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->post(route('import.produk'), [
            'mode' => 'simpan',
            'file' => $this->upload('produk.csv', $this->productCsv("Beras Premium,Sembako,10000,13000,tidak,5,,\n")),
        ])->assertRedirect();

        $product = Product::firstOrFail();
        $this->assertSame(5, (int) $product->quantity_in_stock);

        $this->actingAs($admin)->post(route('import.produk'), [
            'mode' => 'simpan',
            'file' => $this->upload('produk.csv', $this->productCsv("beras premium,Sembako,11000,14000,tidak,2,,\n")),
        ])->assertRedirect();

        $product->refresh();
        $this->assertDatabaseCount('products', 1);
        $this->assertSame(7, (int) $product->quantity_in_stock);
        $this->assertSame(2, $product->batches()->count());
        $this->assertSame(14000.0, (float) $product->harga_jual);
    }

    public function test_product_import_carries_expiry_when_flagged(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->post(route('import.produk'), [
            'mode' => 'simpan',
            'file' => $this->upload('produk.csv', $this->productCsv(
                "Susu UHT,Minuman,8000,10000,ya,3,2027-01-31,Susu\n"
            )),
        ])->assertRedirect();

        $batch = Product::firstOrFail()->batches()->firstOrFail();
        $this->assertSame('2027-01-31', $batch->expiry_date->format('Y-m-d'));
        $this->assertTrue(Product::firstOrFail()->has_expiry);
    }

    public function test_product_dry_run_writes_nothing(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->post(route('import.produk'), [
            'mode' => 'periksa',
            'file' => $this->upload('produk.csv', $this->productCsv("Gula,Sembako,12000,15000,tidak,4,,\n")),
        ])->assertRedirect();

        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('categories', 0);
        $this->assertDatabaseHas('import_batches', ['type' => 'produk', 'mode' => 'periksa', 'failed_rows' => 0]);
    }

    public function test_templates_and_error_reports_are_downloadable_and_admin_only(): void
    {
        $admin = $this->user('admin');
        $kasir = $this->user('kasir');

        $response = $this->actingAs($admin)->get(route('import.template', 'anggota'));
        $response->assertOk();
        $this->assertStringStartsWith('PK', $response->streamedContent());

        $this->actingAs($kasir)->get(route('import.index'))->assertForbidden();
        $this->actingAs($kasir)->post(route('import.anggota'), [])->assertForbidden();
    }

    public function test_temporary_passwords_are_downloadable_once_after_import(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->post(route('import.anggota'), [
            'mode' => 'simpan',
            'file' => $this->upload('karyawan.csv', $this->employeeCsv("IMP020,Unduh Sandi,kasir,,,0812,,\n")),
        ])->assertRedirect();

        $response = $this->actingAs($admin)->get(route('import.passwords'));
        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString('IMP020', $csv);
        $this->assertStringContainsString('kata_sandi', $csv);
    }

    public function test_employee_import_accepts_ndp_header_alias(): void
    {
        $admin = $this->user('admin');
        $csv = "ndp,nama,peran,bagian,jabatan,phone,email,is_active\nNDP001,Pegawai NDP,anggota,,,0812,,1\n";

        $this->actingAs($admin)->post(route('import.anggota'), [
            'mode' => 'simpan',
            'file' => $this->upload('ndp.csv', $csv),
        ])->assertRedirect(route('import.index'));

        $this->assertDatabaseHas('users', ['nomor_anggota' => 'NDP001', 'name' => 'Pegawai NDP']);
    }
}
