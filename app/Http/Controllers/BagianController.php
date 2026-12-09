<?php

namespace App\Http\Controllers;

use App\Models\Bagian;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

class BagianController extends Controller
{
    public function index()
    {
        return view('contents.bagian', [
            'bagians' => Bagian::with(['induk', 'kepala'])->withCount('anggota')->orderBy('nama')->get(),
            'indukOptions' => Bagian::where('is_active', true)->orderBy('nama')->get(),
            'userOptions' => User::aktif()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, AuditLogger $audit)
    {
        $validated = $request->validate([
            'nama' => 'required|string|max:255|unique:bagian,nama',
            'induk_id' => ['nullable', 'exists:bagian,id'],
            'kepala_user_id' => ['nullable', 'exists:users,user_id'],
        ]);

        $bagian = Bagian::create([
            'nama' => $validated['nama'],
            'induk_id' => $validated['induk_id'] ?? null,
            'kepala_user_id' => $validated['kepala_user_id'] ?? null,
            'is_active' => true,
            'created_by' => $request->user()->user_id,
        ]);

        $audit->record('bagian.dibuat', 'bagian', $bagian->id, null, $bagian->only(['nama', 'is_active']));

        return redirect()->route('bagian.index')->with('success', 'Bagian berhasil ditambahkan.');
    }

    public function update(Request $request, Bagian $bagian, AuditLogger $audit)
    {
        $validated = $request->validate([
            'nama' => 'required|string|max:255|unique:bagian,nama,'.$bagian->id,
            'induk_id' => ['nullable', 'exists:bagian,id', 'not_in:'.$bagian->id],
            'kepala_user_id' => ['nullable', 'exists:users,user_id'],
            'is_active' => 'nullable|boolean',
        ]);

        $before = $bagian->only(['nama', 'induk_id', 'kepala_user_id', 'is_active']);
        $bagian->update([
            'nama' => $validated['nama'],
            'induk_id' => $validated['induk_id'] ?? null,
            'kepala_user_id' => $validated['kepala_user_id'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ]);

        $audit->record('bagian.diubah', 'bagian', $bagian->id, $before, $bagian->only(['nama', 'induk_id', 'kepala_user_id', 'is_active']));

        return redirect()->route('bagian.index')->with('success', 'Bagian berhasil diperbarui.');
    }
}
