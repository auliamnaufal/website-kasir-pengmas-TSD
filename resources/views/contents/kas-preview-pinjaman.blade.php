@extends('layouts.app')
@section('content')
<div class="card">
    <div class="card-header bg-secondary text-white d-flex justify-content-between">
        <span>Pratinjau Impor Saldo Awal Pinjaman</span>
        <a href="{{ route('kas.index') }}" class="btn btn-sm btn-light">Batal</a>
    </div>
    <div class="card-body">
        <p class="text-muted">Baris berstatus <strong>tidak cocok</strong> atau <strong>nonaktif</strong> akan dilewati. Perbaiki file dan unggah ulang bila perlu.</p>
        <div class="table-responsive"><table class="table table-sm table-bordered">
            <thead><tr><th>Baris</th><th>Nomor</th><th>Nama</th><th>Pokok</th><th>Tenor</th><th>Angsuran ke</th><th>Status</th><th>Anggota</th></tr></thead>
            <tbody>
            @forelse($rows as $r)
                <tr class="{{ $r['status'] !== 'cocok' ? 'table-warning' : '' }}">
                    <td>{{ $r['baris'] }}</td>
                    <td>{{ $r['row']['nomor_anggota'] ?? '-' }}</td>
                    <td>{{ $r['row']['nama'] ?? '-' }}</td>
                    <td class="text-end">{{ number_format((float) ($r['row']['pokok'] ?? 0), 0, ',', '.') }}</td>
                    <td>{{ $r['row']['tenor'] ?? '-' }}</td>
                    <td>{{ $r['row']['angsuran_ke'] ?? '-' }}</td>
                    <td>{{ $r['status'] }}</td>
                    <td>{{ $r['label'] }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center">Tidak ada baris.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        @if($rows)
            <form method="POST" action="{{ route('kas.impor-pinjaman.confirm') }}">
                @csrf
                <button class="btn btn-primary">Konfirmasi Impor</button>
            </form>
        @endif
    </div>
</div>
@endsection
