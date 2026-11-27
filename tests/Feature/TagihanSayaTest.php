<?php

namespace Tests\Feature;

use App\Models\Piutang;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TagihanSayaTest extends TestCase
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
        ], $overrides));
    }

    private function piutang(User $user, float $amount, string $period = '2026-11'): Piutang
    {
        return Piutang::create([
            'user_id' => $user->user_id,
            'source_type' => 'pembelian',
            'source_id' => 1,
            'amount' => $amount,
            'status' => 'belum_lunas',
            'period' => $period,
        ]);
    }

    public function test_anggota_sees_only_their_own_piutang(): void
    {
        $saya = $this->user('anggota', ['name' => 'Saya Sendiri']);
        $lain = $this->user('anggota', ['name' => 'Orang Lain']);

        $this->piutang($saya, 125000);
        $this->piutang($lain, 999000);

        $response = $this->actingAs($saya)->get(route('tagihan-saya'));

        $response->assertOk();
        $response->assertSee('125.000');
        $response->assertDontSee('999.000');
        $response->assertDontSee('Orang Lain');
    }

    public function test_tagihan_is_grouped_by_period(): void
    {
        $anggota = $this->user('anggota');
        $this->piutang($anggota, 50000, '2026-10');
        $this->piutang($anggota, 75000, '2026-11');

        $response = $this->actingAs($anggota)->get(route('tagihan-saya'));

        $response->assertOk();
        $response->assertSee('Periode 2026-10');
        $response->assertSee('Periode 2026-11');
    }
}
