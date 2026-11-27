<?php

namespace Tests\Feature;

use App\Models\Bagian;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BagianTest extends TestCase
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

    public function test_admin_can_create_and_update_a_bagian(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->post(route('bagian.store'), ['nama' => 'Umum'])
            ->assertRedirect(route('bagian.index'));

        $bagian = Bagian::where('nama', 'Umum')->firstOrFail();
        $this->assertSame($admin->user_id, $bagian->created_by);

        $this->actingAs($admin)->put(route('bagian.update', $bagian->id), [
            'nama' => 'Umum dan Rumah Tangga',
            'is_active' => '0',
        ])->assertRedirect(route('bagian.index'));

        $this->assertDatabaseHas('bagian', [
            'id' => $bagian->id,
            'nama' => 'Umum dan Rumah Tangga',
            'is_active' => false,
        ]);

        $this->assertDatabaseHas('audit_logs', ['action' => 'bagian.dibuat', 'entity_type' => 'bagian']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'bagian.diubah', 'entity_type' => 'bagian']);
    }

    public function test_bagian_name_is_unique(): void
    {
        $admin = $this->user('admin');
        Bagian::create(['nama' => 'Umum', 'is_active' => true]);

        $this->actingAs($admin)->post(route('bagian.store'), ['nama' => 'Umum'])
            ->assertSessionHasErrors('nama');
    }

    public function test_kasir_and_anggota_cannot_manage_bagian(): void
    {
        foreach (['kasir', 'anggota'] as $role) {
            $user = $this->user($role);

            $this->actingAs($user)->get(route('bagian.index'))->assertForbidden();
            $this->actingAs($user)->post(route('bagian.store'), ['nama' => 'Baru'])->assertForbidden();
        }

        $this->assertSame(0, Bagian::count());
    }

    public function test_account_can_be_assigned_to_a_bagian(): void
    {
        $admin = $this->user('admin');
        $bagian = Bagian::create(['nama' => 'Umum', 'is_active' => true]);
        $target = $this->user('anggota');

        $this->actingAs($admin)->put(route('karyawan.update', $target->user_id), [
            'name' => $target->name,
            'role' => 'anggota',
            'bagian_id' => $bagian->id,
            'is_active' => '1',
        ])->assertRedirect(route('karyawan.index'));

        $this->assertSame($bagian->id, $target->fresh()->bagian_id);
        $this->assertSame(1, $bagian->anggota()->count());
    }

    public function test_inactive_bagian_is_not_offered_when_creating_an_account(): void
    {
        Bagian::create(['nama' => 'Aktif', 'is_active' => true]);
        Bagian::create(['nama' => 'Nonaktif', 'is_active' => false]);

        $response = $this->actingAs($this->user('admin'))->get(route('karyawan.create'));

        $response->assertOk();
        $response->assertSee('Aktif');
        $response->assertDontSee('Nonaktif');
    }
}
