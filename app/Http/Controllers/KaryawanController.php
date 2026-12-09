<?php

namespace App\Http\Controllers;

use App\Models\Bagian;
use App\Models\JabatanConfig;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class KaryawanController extends Controller
{
    public function index()
    {
        $karyawans = User::with(['bagian', 'creator'])->orderBy('name')->get();
        $jabatanConfigs = JabatanConfig::orderBy('level')->get();
        $bagians = Bagian::where('is_active', true)->orderBy('nama')->get();

        return view('contents.pegawai', compact('karyawans', 'jabatanConfigs', 'bagians'));
    }

    public function create()
    {
        $jabatanConfigs = JabatanConfig::orderBy('level')->get();
        $bagians = Bagian::where('is_active', true)->orderBy('nama')->get();

        return view('contents.create', compact('jabatanConfigs', 'bagians'));
    }

    public function store(Request $request, AuditLogger $audit)
    {
        $validated = $request->validate([
            'nomor_anggota' => 'required|string|max:64|unique:users,nomor_anggota',
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255|unique:users,email',
            'phone' => 'nullable|string|max:32',
            'role' => ['nullable', Rule::in(User::ROLES)],
            'jabatan' => 'nullable|string|exists:jabatan_configs,jabatan',
            'bagian_id' => 'nullable|exists:bagian,id',
            'kelompok_penagihan' => ['nullable', Rule::in(array_keys(User::KELOMPOK_PENAGIHAN))],
            'is_active' => 'nullable|boolean',
        ], [
            'jabatan.exists' => 'Jabatan tidak terdaftar di konfigurasi jabatan.',
        ]);

        $role = $validated['role'] ?? 'anggota';
        $temporary = $this->loginRole($role) ? Str::password(12) : null;

        $user = User::create([
            'nomor_anggota' => $validated['nomor_anggota'],
            'name' => $validated['name'],
            'email' => $validated['email'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'role' => $role,
            'jabatan' => $validated['jabatan'] ?? null,
            'bagian_id' => $validated['bagian_id'] ?? null,
            'kelompok_penagihan' => $validated['kelompok_penagihan'] ?? 'pegawai_pdam',
            'password' => $temporary === null ? null : Hash::make($temporary),
            'is_active' => $request->boolean('is_active', true),
            'must_change_password' => $temporary !== null,
            'created_by' => $request->user()->user_id,
        ]);

        $audit->record('anggota.dibuat', 'users', $user->user_id, null, $this->auditPayload($user, $audit));

        $redirect = redirect()->route('karyawan.index')
            ->with('success', $temporary === null
                ? 'Data Anggota berhasil dicatat tanpa akun login.'
                : "Akun {$user->name} berhasil dibuat. Kata sandi sementara: {$temporary}");

        return $temporary === null ? $redirect : $redirect->with('temporary_password', $temporary);
    }

    public function update(Request $request, User $karyawan, AuditLogger $audit)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255|unique:users,email,'.$karyawan->user_id.',user_id',
            'phone' => 'nullable|string|max:32',
            'role' => ['required', Rule::in(User::ROLES)],
            'jabatan' => 'nullable|string|exists:jabatan_configs,jabatan',
            'bagian_id' => 'nullable|exists:bagian,id',
            'kelompok_penagihan' => ['nullable', Rule::in(array_keys(User::KELOMPOK_PENAGIHAN))],
            'is_active' => 'nullable|boolean',
        ], [
            'jabatan.exists' => 'Jabatan tidak terdaftar di konfigurasi jabatan.',
        ]);

        $before = $this->auditPayload($karyawan, $audit);

        if ($karyawan->user_id === $request->user()->user_id) {
            if ($validated['role'] !== 'admin' || ! $request->boolean('is_active')) {
                throw ValidationException::withMessages([
                    'role' => 'Anda tidak dapat menurunkan peran atau menonaktifkan akun sendiri.',
                ]);
            }
        }

        $willLogin = $this->loginRole($validated['role']);
        $temporary = null;

        if ($willLogin && ($karyawan->password === null || ! $this->loginRole($karyawan->role))) {
            // Promotion to a login role always issues a temporary password.
            $temporary = Str::password(12);
        }

        $attributes = [
            'name' => $validated['name'],
            'email' => $validated['email'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'role' => $validated['role'],
            'jabatan' => $validated['jabatan'] ?? null,
            'bagian_id' => $validated['bagian_id'] ?? null,
            'kelompok_penagihan' => $validated['kelompok_penagihan'] ?? 'pegawai_pdam',
            'is_active' => $request->boolean('is_active'),
        ];

        if ($temporary !== null) {
            $attributes['password'] = Hash::make($temporary);
            $attributes['must_change_password'] = true;
        } elseif (! $willLogin) {
            // Demotion to Anggota removes the login credential (history stays).
            $attributes['password'] = null;
            $attributes['must_change_password'] = false;
        }

        $karyawan->update($attributes);

        $audit->record('anggota.diubah', 'users', $karyawan->user_id, $before, $this->auditPayload($karyawan, $audit));

        $redirect = redirect()->route('karyawan.index')->with('success', $temporary === null
            ? 'Data Anggota berhasil diperbarui.'
            : "Peran diubah menjadi {$karyawan->role}. Kata sandi sementara: {$temporary}");

        return $temporary === null ? $redirect : $redirect->with('temporary_password', $temporary);
    }

    /** Nonaktifkan akun; riwayat tagihan tetap utuh (ADR-0005). */
    public function nonaktifkan(Request $request, User $karyawan, AuditLogger $audit)
    {
        if ($karyawan->user_id === $request->user()->user_id) {
            throw ValidationException::withMessages([
                'is_active' => 'Anda tidak dapat menonaktifkan akun sendiri.',
            ]);
        }

        $before = $this->auditPayload($karyawan, $audit);
        $karyawan->update(['is_active' => false]);

        $audit->record('anggota.dinonaktifkan', 'users', $karyawan->user_id, $before, $this->auditPayload($karyawan, $audit));

        return redirect()->route('karyawan.index')->with('success', 'Anggota berhasil dinonaktifkan.');
    }

    /** Reset ke kata sandi sementara baru; ditampilkan sekali, tidak pernah disimpan mentah. */
    public function resetPassword(User $karyawan, AuditLogger $audit)
    {
        if (! $this->loginRole($karyawan->role)) {
            throw ValidationException::withMessages([
                'role' => 'Anggota tanpa akses login tidak memiliki kata sandi. Ubah perannya menjadi Kasir terlebih dahulu.',
            ]);
        }

        $temporary = Str::password(12);

        $karyawan->update([
            'password' => Hash::make($temporary),
            'must_change_password' => true,
        ]);

        $audit->record('kata_sandi.direset', 'users', $karyawan->user_id, null, [
            'must_change_password' => true,
        ]);

        return redirect()->route('karyawan.index')
            ->with('success', "Kata sandi sementara untuk {$karyawan->name}: {$temporary}")
            ->with('temporary_password', $temporary);
    }

    private function loginRole(?string $role): bool
    {
        return in_array($role, User::LOGIN_ROLES, true);
    }

    /** @return array<string, mixed> */
    private function auditPayload(User $user, AuditLogger $audit): array
    {
        return $audit->redact($user->only([
            'nomor_anggota', 'name', 'email', 'phone', 'role',
            'jabatan', 'bagian_id', 'kelompok_penagihan', 'is_active', 'must_change_password',
        ]));
    }
}
