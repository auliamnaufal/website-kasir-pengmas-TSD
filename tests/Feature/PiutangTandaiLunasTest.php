<?php

namespace Tests\Feature;

use App\Models\Piutang;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PiutangTandaiLunasTest extends TestCase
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

    private function piutang(User $anggota, array $overrides = []): Piutang
    {
        return Piutang::create(array_merge([
            'user_id' => $anggota->user_id,
            'source_type' => 'pembelian',
            'source_id' => 1,
            'amount' => 100000,
            'status' => 'belum_lunas',
            'period' => Piutang::periodFor(now()),
        ], $overrides));
    }

    public function test_admin_can_mark_a_piutang_as_lunas(): void
    {
        $admin = $this->user('admin');
        $anggota = $this->user('anggota');
        $piutang = $this->piutang($anggota);

        $response = $this->actingAs($admin)->put(route('piutang.tandai-lunas', $piutang));

        $response->assertRedirect();
        $piutang->refresh();
        $this->assertSame('lunas', $piutang->status);
        $this->assertNotNull($piutang->settled_at);
        $this->assertSame($admin->user_id, $piutang->settled_by);
    }

    public function test_kasir_can_mark_a_piutang_as_lunas(): void
    {
        $kasir = $this->user('kasir');
        $piutang = $this->piutang($this->user('anggota'));

        $this->actingAs($kasir)->put(route('piutang.tandai-lunas', $piutang))->assertRedirect();

        $this->assertSame('lunas', $piutang->fresh()->status);
    }

    public function test_anggota_cannot_mark_a_piutang_as_lunas(): void
    {
        $anggota = $this->user('anggota');
        $piutang = $this->piutang($this->user('anggota'));

        $this->actingAs($anggota)->put(route('piutang.tandai-lunas', $piutang))->assertForbidden();

        $this->assertDatabaseHas('piutang', ['id' => $piutang->id, 'status' => 'belum_lunas']);
    }

    public function test_marking_an_already_lunas_piutang_is_rejected(): void
    {
        // Decision: reject (422) rather than silently re-settle — settled_at/settled_by
        // is an audit trail of the FIRST settlement (spec #3 story 18) and should not
        // be overwritten by a later click.
        $admin = $this->user('admin');
        $piutang = $this->piutang($this->user('anggota'), [
            'status' => 'lunas',
            'settled_at' => '2026-01-01 00:00:00',
            'settled_by' => $admin->user_id,
        ]);

        $response = $this->actingAs($admin)->put(route('piutang.tandai-lunas', $piutang));

        $response->assertSessionHasErrors('status');
        $piutang->refresh();
        $this->assertSame('2026-01-01 00:00:00', $piutang->settled_at->format('Y-m-d H:i:s'));
    }
}
