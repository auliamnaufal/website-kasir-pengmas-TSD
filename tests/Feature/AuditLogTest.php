<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLogTest extends TestCase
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

    public function test_login_success_and_failure_are_recorded(): void
    {
        $this->user('kasir', ['nomor_anggota' => 'KSR1', 'password' => bcrypt('secret123')]);

        $this->post(route('login.submit'), [
            'nomor_anggota' => 'KSR1',
            'password' => 'salah',
        ])->assertSessionHasErrors('nomor_anggota');

        $this->post(route('login.submit'), [
            'nomor_anggota' => 'KSR1',
            'password' => 'secret123',
        ])->assertRedirect();

        $this->assertDatabaseHas('audit_logs', ['action' => 'login.gagal', 'entity_type' => 'users']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'login.berhasil', 'entity_type' => 'users']);
    }

    public function test_audit_never_stores_the_password(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->post(route('karyawan.store'), [
            'nomor_anggota' => 'ANG-AUDIT',
            'name' => 'Rahasia',
            'password' => 'super-secret-password',
            'password_confirmation' => 'super-secret-password',
        ])->assertRedirect();

        $serialized = AuditLog::all()->map(fn (AuditLog $log) => json_encode([$log->before, $log->after]))->implode(' ');

        $this->assertStringNotContainsString('super-secret-password', $serialized);
        $this->assertDatabaseHas('audit_logs', ['action' => 'anggota.dibuat', 'entity_type' => 'users']);
    }

    public function test_audit_logger_redacts_sensitive_keys_recursively(): void
    {
        $log = app(AuditLogger::class)->record('uji.rahasia', 'users', 1, null, [
            'password' => 'plain',
            'nested' => ['token' => 'abc', 'safe' => 'visible'],
        ]);

        $this->assertSame('[REDACTED]', $log->after['password']);
        $this->assertSame('[REDACTED]', $log->after['nested']['token']);
        $this->assertSame('visible', $log->after['nested']['safe']);
    }

    public function test_only_admin_can_read_the_audit_page(): void
    {
        $this->actingAs($this->user('admin'))->get(route('audit.index'))->assertOk();
        $this->actingAs($this->user('kasir'))->get(route('audit.index'))->assertForbidden();
        $this->actingAs($this->user('anggota'))->get(route('audit.index'))->assertForbidden();
    }

    public function test_audit_page_filters_by_action(): void
    {
        $admin = $this->user('admin');
        $audit = app(AuditLogger::class);

        $audit->record('kategori.satu', 'users', 1, null, ['name' => 'SatuNama']);
        $audit->record('kategori.dua', 'users', 2, null, ['name' => 'DuaNama']);

        $response = $this->actingAs($admin)->get(route('audit.index', ['action' => 'kategori.satu']));

        $response->assertOk();
        $response->assertSee('SatuNama');
        $response->assertDontSee('DuaNama');
    }

    public function test_employee_deactivation_is_audited_with_before_and_after(): void
    {
        $admin = $this->user('admin');
        $target = $this->user('anggota');

        $this->actingAs($admin)->patch(route('karyawan.nonaktifkan', $target->user_id));

        $log = AuditLog::where('action', 'anggota.dinonaktifkan')->firstOrFail();
        $this->assertSame($admin->user_id, $log->actor_id);
        $this->assertSame('users', $log->entity_type);
        $this->assertSame((string) $target->user_id, $log->entity_id);
        $this->assertTrue($log->before['is_active']);
        $this->assertFalse($log->after['is_active']);
    }
}
