<?php

namespace App\Http\Controllers;

use App\Models\MataAnggaran;
use App\Models\Pengaturan;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

class PengaturanController extends Controller
{
    public function index()
    {
        return view('contents.pengaturan', [
            'pengaturan' => Pengaturan::orderBy('kunci')->get()->keyBy('kunci'),
            'anggaran' => MataAnggaran::orderBy('kode')->get(),
            'users' => User::aktif()->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, AuditLogger $audit)
    {
        $data = $request->validate([
            'nama_instansi' => ['nullable', 'string', 'max:255'],
            'nama_koperasi' => ['nullable', 'string', 'max:255'],
            'kota' => ['nullable', 'string', 'max:100'],
            'ketua' => ['nullable', 'string', 'max:255'],
            'bendahara_sp' => ['nullable', 'string', 'max:255'],
            'bendahara_pertokoan' => ['nullable', 'string', 'max:255'],
            'administrator_pertokoan' => ['nullable', 'string', 'max:255'],
        ]);

        $before = Pengaturan::all()->pluck('nilai', 'kunci')->all();
        foreach ($data as $kunci => $nilai) {
            Pengaturan::simpan($kunci, $nilai);
        }
        $audit->record('pengaturan.diubah', 'pengaturan', null, $before, $data);

        return redirect()->route('pengaturan.index')->with('success', 'Pengaturan laporan disimpan.');
    }

    public function storeAnggaran(Request $request, AuditLogger $audit)
    {
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:32', 'unique:mata_anggaran,kode'],
            'nama' => ['required', 'string', 'max:255'],
            'kelompok' => ['nullable', 'string', 'max:100'],
        ]);

        $row = MataAnggaran::create($data + ['is_active' => true]);
        $audit->record('mata_anggaran.dibuat', 'mata_anggaran', $row->id, null, $data);

        return back()->with('success', 'Mata Anggaran ditambahkan.');
    }

    public function updateAnggaran(Request $request, MataAnggaran $mataAnggaran, AuditLogger $audit)
    {
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:32', 'unique:mata_anggaran,kode,'.$mataAnggaran->id],
            'nama' => ['required', 'string', 'max:255'],
            'kelompok' => ['nullable', 'string', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $before = $mataAnggaran->only(['kode', 'nama', 'kelompok', 'is_active']);
        $mataAnggaran->update([
            'kode' => $data['kode'], 'nama' => $data['nama'], 'kelompok' => $data['kelompok'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ]);
        $audit->record('mata_anggaran.diubah', 'mata_anggaran', $mataAnggaran->id, $before, $data);

        return back()->with('success', 'Mata Anggaran diperbarui.');
    }
}
