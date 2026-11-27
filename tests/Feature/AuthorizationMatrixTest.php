<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            'kasir.index',
            'products.index',
            'karyawan.index',
            'jabatan-config.index',
            'bagian.index',
            'audit.index',
            'simpan-pinjam.index',
            'kredit.index',
            'simpanan.index',
            'tagihan-saya',
        ] as $route) {
            $this->actingAs($admin)->get(route($route))->assertOk();
        }
    }

    public function test_kasir_reaches_operational_pages_but_not_admin_management(): void
    {
        $kasir = $this->user('kasir');

        foreach ([
            'admin.dashboard',
            'kasir.index',
            'products.index',
            'karyawan.index',
            'simpan-pinjam.index',
            'kredit.index',
            'simpanan.index',
            'tagihan-saya',
        ] as $route) {
            $this->actingAs($kasir)->get(route($route))->assertOk();
        }

        foreach ([
            'karyawan.create',
            'jabatan-config.index',
            'bagian.index',
            'audit.index',
        ] as $route) {
            $this->actingAs($kasir)->get(route($route))->assertForbidden();
        }
    }

    public function test_anggota_is_limited_to_their_own_tagihan_and_password_page(): void
    {
        $anggota = $this->user('anggota');

        $this->actingAs($anggota)->get(route('tagihan-saya'))->assertOk();
        $this->actingAs($anggota)->get(route('password.edit'))->assertOk();

        foreach ([
            'admin.dashboard',
            'kasir.index',
            'products.index',
            'karyawan.index',
            'simpan-pinjam.index',
            'kredit.index',
            'simpanan.index',
        ] as $route) {
            $this->actingAs($anggota)->get(route($route))->assertForbidden();
        }
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('kasir.index'))->assertRedirect(route('login'));
        $this->post(route('kasir.prosespembayaran'), [])->assertRedirect(route('login'));
        $this->get(route('tagihan-saya'))->assertRedirect(route('login'));
    }

    public function test_removed_salary_routes_are_gone(): void
    {
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('karyawan.update-gaji-jabatan'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('karyawan.destroy'));
    }
}
