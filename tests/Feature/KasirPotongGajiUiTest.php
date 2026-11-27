<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KasirPotongGajiUiTest extends TestCase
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

    private function anggota(string $name, bool $active = true): User
    {
        return User::create([
            'nomor_anggota' => 'ANG'.uniqid(),
            'name' => $name,
            'password' => bcrypt('password'),
            'role' => 'anggota',
            'is_active' => $active,
        ]);
    }

    public function test_kasir_page_lists_every_active_member_for_potong_gaji(): void
    {
        $this->anggota('Anggota Aktif');
        $this->anggota('Anggota Nonaktif', false);

        $response = $this->actingAs($this->kasir())->get(route('kasir.index'));

        $response->assertOk();
        $response->assertSee('Pembayaran Potong Gaji');
        $response->assertSee('Anggota Aktif');
        $response->assertDontSee('Anggota Nonaktif');
    }

    public function test_member_role_cannot_open_the_cashier(): void
    {
        $this->actingAs($this->anggota('Anggota'))->get(route('kasir.index'))->assertForbidden();
    }
}
