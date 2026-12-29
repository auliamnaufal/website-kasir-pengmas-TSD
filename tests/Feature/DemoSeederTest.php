<?php

namespace Tests\Feature;

use App\Models\KreditBarang;
use App\Models\Pinjaman;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Seeder demo dipakai untuk QA end-to-end. Test ini menjaganya tetap jalan
 * saat aturan service berubah, dan menjamin seeder aman dijalankan ulang.
 */
class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seed_lengkap_menghasilkan_semua_status_di_kedua_unit(): void
    {
        $this->seed(DatabaseSeeder::class);

        foreach (['disetujui', 'lunas', 'ditolak'] as $status) {
            $this->assertTrue(KreditBarang::where('status', $status)->exists(), "kredit {$status}");
        }
        foreach (['aktif', 'lunas', 'ditolak'] as $status) {
            $this->assertTrue(Pinjaman::where('status', $status)->exists(), "pinjaman {$status}");
        }
        $this->assertDatabaseHas('users', ['nomor_anggota' => 'KOPKAR01', 'role' => 'admin']);
    }

    public function test_migrasi_mengganti_admin_adm00001_menjadi_kopkar01(): void
    {
        \App\Models\User::create([
            'nomor_anggota' => 'ADM00001',
            'name' => 'Admin Lama',
            'password' => 'secret-hash',
            'role' => 'admin',
            'must_change_password' => false,
        ]);

        $migration = require database_path('migrations/2026_12_29_000100_rename_default_admin_to_kopkar01.php');
        $migration->up();

        $this->assertDatabaseHas('users', ['nomor_anggota' => 'KOPKAR01', 'password' => 'secret-hash']);
        $this->assertDatabaseMissing('users', ['nomor_anggota' => 'ADM00001']);
    }

    public function test_seed_ulang_tidak_menggandakan_data(): void
    {
        $this->seed(DatabaseSeeder::class);
        $kredit = KreditBarang::count();
        $pinjaman = Pinjaman::count();

        $this->seed(\Database\Seeders\DemoSeeder::class);

        $this->assertSame($kredit, KreditBarang::count());
        $this->assertSame($pinjaman, Pinjaman::count());
    }
}
