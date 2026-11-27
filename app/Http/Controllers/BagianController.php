<?php

namespace App\Http\Controllers;

use App\Models\Bagian;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

class BagianController extends Controller
{
    public function index()
    {
        return view('contents.bagian', [
            'bagians' => Bagian::withCount('anggota')->orderBy('nama')->get(),
        ]);
    }

    public function store(Request $request, AuditLogger $audit)
    {
        $validated = $request->validate([
            'nama' => 'required|string|max:255|unique:bagian,nama',
        ]);

        $bagian = Bagian::create([
            'nama' => $validated['nama'],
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
            'is_active' => 'nullable|boolean',
        ]);

        $before = $bagian->only(['nama', 'is_active']);
        $bagian->update([
            'nama' => $validated['nama'],
            'is_active' => $request->boolean('is_active'),
        ]);

        $audit->record('bagian.diubah', 'bagian', $bagian->id, $before, $bagian->only(['nama', 'is_active']));

        return redirect()->route('bagian.index')->with('success', 'Bagian berhasil diperbarui.');
    }
}
