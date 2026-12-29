<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AuthorizationMatrixTest extends TestCase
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

    public function test_admin_can_reach_every_operational_page(): void
    {
        $admin = $this->user('admin');

        foreach ([
            'admin.dashboard',
            'admin.monthlyreport',
            'kasir.index',
            'products.index',
            'karyawan.index',
            'jabatan-config.index',
            'bagian.index',
            'audit.index',
            'import.index',
            'simpan-pinjam.index',
            'kredit.index',
            'simpanan.index',
            'tagihan.index',
            'retur.index',
            'opname.index',
            'persediaan.harian',
        ] as $route) {
            $this->actingAs($admin)->get(route($route))->assertOk();
        }
    }

    public function test_kasir_reaches_operational_pages_but_not_admin_management(): void
    {
        $kasir = $this->user('kasir');

        foreach ([
            'admin.dashboard',
            'admin.monthlyreport',
            'kasir.index',
            'products.index',
            'tagihan.index',
            'retur.index',
            'opname.index',
        ] as $route) {
            $this->actingAs($kasir)->get(route($route))->assertOk();
        }

        foreach ([
            'karyawan.index',
            'karyawan.create',
            'jabatan-config.index',
            'bagian.index',
            'audit.index',
            'import.index',
            'simpan-pinjam.index',
            'kredit.index',
            'simpanan.index',
            'persediaan.harian',
            'persediaan.rekap',
        ] as $route) {
            $this->actingAs($kasir)->get(route($route))->assertForbidden();
        }
    }

    public function test_kasir_cannot_change_product_master_or_financial_corrections(): void
    {
        $kasir = $this->user('kasir');

        $this->actingAs($kasir)->post(route('products.store'), [])->assertForbidden();
        $this->actingAs($kasir)->put(route('products.update', '123456'), [])->assertForbidden();
        $this->actingAs($kasir)->patch(route('products.nonaktifkan', '123456'))->assertForbidden();
        $this->actingAs($kasir)->post(route('products.category.store'), [])->assertForbidden();
        $this->actingAs($kasir)->post(route('tagihan.penyesuaian'), [])->assertForbidden();
        $this->actingAs($kasir)->post(route('simpan-pinjam.store'), [])->assertForbidden();
        $this->actingAs($kasir)->post(route('kredit.store'), [])->assertForbidden();
        $this->actingAs($kasir)->post(route('simpanan.sukarela'), [])->assertForbidden();
    }

    public function test_anggota_only_reaches_their_own_tagihan_pages(): void
    {
        $anggota = $this->user('anggota');

        $this->actingAs($anggota)->get(route('tagihan-saya'))->assertOk();

        foreach (['admin.dashboard', 'kasir.index', 'products.index', 'tagihan.index', 'laporan.index', 'karyawan.index'] as $route) {
            $this->actingAs($anggota)->get(route($route))->assertForbidden();
        }
    }

    public function test_admin_and_kasir_are_kept_out_of_the_anggota_pages(): void
    {
        foreach (['admin', 'kasir'] as $role) {
            $this->actingAs($this->user($role))->get(route('tagihan-saya'))->assertForbidden();
        }
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('kasir.index'))->assertRedirect(route('login'));
        $this->post(route('kasir.prosespembayaran'), [])->assertRedirect(route('login'));
        $this->get(route('tagihan.index'))->assertRedirect(route('login'));
    }

    public function test_removed_anggota_and_legacy_routes_are_gone(): void
    {
        $this->assertFalse(Route::has('import.karyawan'));
        $this->assertFalse(Route::has('kasir.cetakstruk'));
        $this->assertFalse(Route::has('karyawan.update-gaji-jabatan'));
        $this->assertFalse(Route::has('karyawan.destroy'));
    }
}
