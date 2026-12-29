<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LoginPasswordTest extends TestCase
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

    public function test_login_uses_nomor_anggota_and_redirects_per_role(): void
    {
        $admin = $this->user('admin', ['nomor_anggota' => 'ADM1']);
        $kasir = $this->user('kasir', ['nomor_anggota' => 'KSR1']);

        $this->post(route('login.submit'), ['nomor_anggota' => 'ADM1', 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));
        auth()->logout();

        $this->post(route('login.submit'), ['nomor_anggota' => 'KSR1', 'password' => 'password'])
            ->assertRedirect(route('kasir.index'));

        $this->assertAuthenticatedAs($kasir);
        $this->assertNotSame($admin->user_id, $kasir->user_id);
    }

    public function test_anggota_logs_in_and_lands_on_their_own_tagihan(): void
    {
        $anggota = $this->user('anggota', ['nomor_anggota' => 'ANG1']);

        $this->post(route('login.submit'), ['nomor_anggota' => 'ANG1', 'password' => 'password'])
            ->assertRedirect(route('tagihan-saya'));

        $this->assertAuthenticatedAs($anggota);
    }

    public function test_anggota_without_issued_password_cannot_log_in(): void
    {
        $this->user('anggota', ['nomor_anggota' => 'ANG2', 'password' => null]);

        $this->post(route('login.submit'), ['nomor_anggota' => 'ANG2', 'password' => 'password'])
            ->assertSessionHasErrors('nomor_anggota');

        $this->assertGuest();
    }

    public function test_account_without_password_cannot_log_in(): void
    {
        $this->user('kasir', ['nomor_anggota' => 'KSR-NULL', 'password' => null]);

        $this->post(route('login.submit'), ['nomor_anggota' => 'KSR-NULL', 'password' => 'apa-saja'])
            ->assertSessionHasErrors('nomor_anggota');

        $this->assertGuest();
    }

    public function test_inactive_account_cannot_log_in(): void
    {
        $this->user('kasir', ['nomor_anggota' => 'KSR-OFF', 'is_active' => false]);

        $this->post(route('login.submit'), ['nomor_anggota' => 'KSR-OFF', 'password' => 'password'])
            ->assertSessionHasErrors('nomor_anggota');

        $this->assertGuest();
    }

    public function test_login_is_throttled_after_five_attempts_per_minute(): void
    {
        $this->user('kasir', ['nomor_anggota' => 'KSR-THROTTLE']);

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.submit'), ['nomor_anggota' => 'KSR-THROTTLE', 'password' => 'salah']);
        }

        $this->post(route('login.submit'), ['nomor_anggota' => 'KSR-THROTTLE', 'password' => 'password'])
            ->assertSessionHasErrors('nomor_anggota');

        $this->assertGuest();
    }

    public function test_account_with_temporary_password_is_forced_to_change_it(): void
    {
        $user = $this->user('kasir', [
            'nomor_anggota' => 'KSR-TEMP',
            'must_change_password' => true,
        ]);

        $this->actingAs($user)->get(route('kasir.index'))->assertRedirect(route('password.edit'));
        $this->actingAs($user)->get(route('admin.dashboard'))->assertRedirect(route('password.edit'));
    }

    public function test_user_can_change_their_password(): void
    {
        $user = $this->user('kasir', ['nomor_anggota' => 'KSR-PW']);

        $this->actingAs($user)->put(route('password.update'), [
            'current_password' => 'password',
            'password' => 'password-baru',
            'password_confirmation' => 'password-baru',
        ])->assertRedirect($user->home_route);

        $this->assertTrue(Hash::check('password-baru', $user->fresh()->password));
        $this->assertFalse($user->fresh()->must_change_password);
        $this->assertDatabaseHas('audit_logs', ['action' => 'kata_sandi.diubah', 'entity_id' => (string) $user->user_id]);
    }

    public function test_new_password_must_be_long_enough_and_different(): void
    {
        $user = $this->user('kasir');

        $this->actingAs($user)->put(route('password.update'), [
            'current_password' => 'password',
            'password' => 'pendek',
            'password_confirmation' => 'pendek',
        ])->assertSessionHasErrors('password');

        $this->actingAs($user)->put(route('password.update'), [
            'current_password' => 'password',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasErrors('password');
    }

    public function test_wrong_current_password_is_rejected(): void
    {
        $user = $this->user('kasir');

        $this->actingAs($user)->put(route('password.update'), [
            'current_password' => 'salah',
            'password' => 'password-baru',
            'password_confirmation' => 'password-baru',
        ])->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_admin_reset_generates_a_working_temporary_password(): void
    {
        $admin = $this->user('admin');
        $target = $this->user('kasir', ['nomor_anggota' => 'KSR-RESET']);

        $response = $this->actingAs($admin)->post(route('karyawan.reset-password', $target->user_id));
        $temporary = session('temporary_password');

        $this->assertNotEmpty($temporary);
        $this->assertTrue(Hash::check($temporary, $target->fresh()->password));
        $this->assertTrue($target->fresh()->must_change_password);

        auth()->logout();
        $this->post(route('login.submit'), ['nomor_anggota' => 'KSR-RESET', 'password' => $temporary])
            ->assertRedirect(route('kasir.index'));
        $this->actingAs($target->fresh())->get(route('kasir.index'))->assertRedirect(route('password.edit'));
    }

    public function test_failed_login_is_logged_without_leaking_the_attempted_password(): void
    {
        $this->post(route('login.submit'), ['nomor_anggota' => 'TIDAK-ADA', 'password' => 'rahasia-sekali']);

        $log = AuditLog::where('action', 'login.gagal')->firstOrFail();
        $this->assertStringNotContainsString('rahasia-sekali', json_encode($log->after));
        $this->assertSame('TIDAK-ADA', $log->after['nomor_anggota']);
    }
}
