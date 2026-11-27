<?php

namespace Tests\Feature;

use App\Models\Bagian;
use App\Models\JabatanConfig;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeMasterTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create([
            'nomor_anggota' => 'ADM-'.uniqid(),
            'name' => 'Admin',
            'password' => bcrypt('password'),
            'role' => 'admin',
            'must_change_password' => false,
        ]);
    }

    private function staffJabatan(): JabatanConfig
    {
        return JabatanConfig::create([
            'jabatan' => 'Staff',
            'level' => 1,
            'simpanan_wajib' => 100000,
            'max_potongan_persen' => 50,
        ]);
    }

    public function test_admin_creates_account_with_manual_nomor_anggota_and_default_role_anggota(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('karyawan.store'), [
            'nomor_anggota' => 'ANG00123',
            'name' => 'Budi',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertRedirect(route('karyawan.index'));

        $this->assertDatabaseHas('users', [
            'nomor_anggota' => 'ANG00123',
            'name' => 'Budi',
            'role' => 'anggota',
            'is_active' => true,
            'must_change_password' => true,
            'created_by' => $admin->user_id,
        ]);
    }

    public function test_nomor_anggota_is_required_and_unique(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('karyawan.store'), [
            'name' => 'Tanpa Nomor',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('nomor_anggota');

        User::create([
            'nomor_anggota' => 'ANG1',
            'name' => 'Existing',
            'password' => bcrypt('password'),
            'role' => 'anggota',
        ]);

        $this->actingAs($admin)->post(route('karyawan.store'), [
            'nomor_anggota' => 'ANG1',
            'name' => 'Duplikat',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('nomor_anggota');

        $this->assertDatabaseMissing('users', ['name' => 'Duplikat']);
    }

    public function test_email_and_nik_are_optional(): void
    {
        $this->actingAs($this->admin())->post(route('karyawan.store'), [
            'nomor_anggota' => 'ANG002',
            'name' => 'Tanpa Kontak',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('karyawan.index'));

        $user = User::where('nomor_anggota', 'ANG002')->firstOrFail();
        $this->assertNull($user->email);
        $this->assertNull($user->nik);
    }

    public function test_nomor_anggota_cannot_be_changed_after_creation(): void
    {
        $user = User::create([
            'nomor_anggota' => 'ANG003',
            'name' => 'Budi',
            'password' => bcrypt('password'),
            'role' => 'anggota',
        ]);

        $this->actingAs($this->admin())->put(route('karyawan.update', $user->user_id), [
            'name' => 'Budi Santoso',
            'role' => 'anggota',
            'nomor_anggota' => 'ANG999',
        ]);

        $this->assertSame('ANG003', $user->fresh()->nomor_anggota);
    }

    public function test_admin_can_update_role_and_bagian(): void
    {
        $bagian = Bagian::create(['nama' => 'Umum', 'is_active' => true]);
        $user = User::create([
            'nomor_anggota' => 'ANG004',
            'name' => 'Budi',
            'password' => bcrypt('password'),
            'role' => 'anggota',
        ]);

        $this->actingAs($this->admin())->put(route('karyawan.update', $user->user_id), [
            'name' => 'Budi Santoso',
            'role' => 'kasir',
            'bagian_id' => $bagian->id,
            'email' => 'budi@example.com',
            'phone' => '08123456789',
            'is_active' => '1',
        ])->assertRedirect(route('karyawan.index'));

        $this->assertDatabaseHas('users', [
            'user_id' => $user->user_id,
            'name' => 'Budi Santoso',
            'role' => 'kasir',
            'bagian_id' => $bagian->id,
            'email' => 'budi@example.com',
            'phone' => '08123456789',
        ]);
    }

    public function test_admin_deactivates_instead_of_deleting(): void
    {
        $admin = $this->admin();
        $user = User::create([
            'nomor_anggota' => 'ANG005',
            'name' => 'Budi',
            'password' => bcrypt('password'),
            'role' => 'anggota',
        ]);

        $this->actingAs($admin)
            ->patch(route('karyawan.nonaktifkan', $user->user_id))
            ->assertRedirect(route('karyawan.index'));

        $this->assertDatabaseHas('users', ['user_id' => $user->user_id, 'is_active' => false]);
    }

    public function test_admin_can_reset_password_to_a_temporary_one(): void
    {
        $admin = $this->admin();
        $user = User::create([
            'nomor_anggota' => 'ANG006',
            'name' => 'Budi',
            'password' => bcrypt('password'),
            'role' => 'anggota',
            'must_change_password' => false,
        ]);

        $this->actingAs($admin)
            ->post(route('karyawan.reset-password', $user->user_id))
            ->assertRedirect(route('karyawan.index'))
            ->assertSessionHas('temporary_password');

        $this->assertTrue($user->fresh()->must_change_password);
        $this->assertNotSame('password', $user->fresh()->password);
    }

    public function test_kasir_can_view_the_account_list_but_cannot_create_or_update(): void
    {
        $kasir = User::create([
            'nomor_anggota' => 'ANG007',
            'name' => 'Kasir',
            'password' => bcrypt('password'),
            'role' => 'kasir',
            'must_change_password' => false,
        ]);
        $target = User::create([
            'nomor_anggota' => 'ANG008',
            'name' => 'Target',
            'password' => bcrypt('password'),
            'role' => 'anggota',
        ]);

        $this->actingAs($kasir)->get(route('karyawan.index'))->assertOk();
        $this->actingAs($kasir)->get(route('karyawan.create'))->assertForbidden();
        $this->actingAs($kasir)->post(route('karyawan.store'), [])->assertForbidden();
        $this->actingAs($kasir)->put(route('karyawan.update', $target->user_id), [])->assertForbidden();
    }

    public function test_admin_cannot_demote_or_deactivate_their_own_account(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->put(route('karyawan.update', $admin->user_id), [
            'name' => $admin->name,
            'role' => 'anggota',
            'is_active' => '1',
        ])->assertSessionHasErrors('role');

        $this->actingAs($admin)->put(route('karyawan.update', $admin->user_id), [
            'name' => $admin->name,
            'role' => 'admin',
            'is_active' => '0',
        ])->assertSessionHasErrors('role');

        $this->assertDatabaseHas('users', ['user_id' => $admin->user_id, 'role' => 'admin', 'is_active' => true]);
    }

    public function test_nomor_anggota_is_immutable_at_the_model_level(): void
    {
        $user = User::create([
            'nomor_anggota' => 'ANG-IMMUTABLE',
            'name' => 'Budi',
            'password' => bcrypt('password'),
            'role' => 'anggota',
        ]);

        $this->expectException(\InvalidArgumentException::class);

        $user->update(['nomor_anggota' => 'ANG-BARU']);
    }

    public function test_karyawan_create_form_shows_identity_fields_without_gaji(): void
    {
        $this->staffJabatan();

        $response = $this->actingAs($this->admin())->get(route('karyawan.create'));

        $response->assertOk();
        $response->assertSee('name="nomor_anggota"', false);
        $response->assertSee('name="phone"', false);
        $response->assertSee('name="bagian_id"', false);
        $response->assertDontSee('name="gaji"', false);
        $response->assertSee('name="jabatan"', false);
    }
}
