@extends('layouts.app')

@section('content')
<div class="container-fluid mt-4">
    <div class="card">
        <div class="card-header bg-secondary text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Tagihan</h5>
            <div>
                <a href="{{ route('tagihan.export', request()->query()) }}" class="btn btn-sm btn-light">Export XLSX</a>
                <button type="button" class="btn btn-sm btn-light" onclick="window.print()">Cetak</button>
            </div>
        </div>
        <div class="card-body">
            <form method="GET" action="{{ route('tagihan.index') }}" class="row g-2 align-items-end mb-4">
                <div class="col-md-2">
                    <label class="form-label">Periode</label>
                    <input type="month" name="period" value="{{ $filters['period'] ?? '' }}" class="form-control">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Jenis pemilik</label>
                    <select name="owner_type" id="filter-owner-type" class="form-select">
                        <option value="">Semua</option>
                        <option value="anggota" @selected(($filters['owner_type'] ?? '') === 'anggota')>Anggota</option>
                        <option value="bagian" @selected(($filters['owner_type'] ?? '') === 'bagian')>Bagian</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Anggota</label>
                    <select name="owner_id" id="filter-anggota" class="form-select">
                        <option value="">Semua anggota</option>
                        @foreach($anggotaOptions as $anggota)
                            <option value="{{ $anggota->user_id }}" @selected(($filters['owner_type'] ?? '') === 'anggota' && (int) ($filters['owner_id'] ?? 0) === $anggota->user_id)>
                                {{ $anggota->name }} ({{ $anggota->nomor_anggota }})
                            </option>
                        @endforeach
                    </select>
                    <select id="filter-bagian" class="form-select" disabled>
                        <option value="">Semua bagian</option>
                        @foreach($bagianOptions as $bagian)
                            <option value="{{ $bagian->id }}" @selected(($filters['owner_type'] ?? '') === 'bagian' && (int) ($filters['owner_id'] ?? 0) === $bagian->id)>
                                {{ $bagian->nama }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="">Semua</option>
                        <option value="belum_lunas" @selected(($filters['status'] ?? '') === 'belum_lunas')>Belum lunas</option>
                        <option value="lunas" @selected(($filters['status'] ?? '') === 'lunas')>Lunas</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary">Terapkan</button>
                    <a href="{{ route('tagihan.index') }}" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>

            @if(session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif

            <div class="table-responsive">
                <table class="table table-bordered table-sm align-middle">
                    <thead class="bg-light">
                        <tr>
                            <th>Pemilik</th>
                            <th>Nomor</th>
                            <th>Periode</th>
                            <th class="text-end">Jumlah baris</th>
                            <th class="text-end">Total</th>
                            <th>Status</th>
                            <th>Tanggal pelunasan</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($groups as $group)
                            <tr>
                                <td>
                                    {{ $group['owner_name'] }}
                                    <span class="badge bg-secondary">{{ $group['owner_type'] === 'anggota' ? 'Anggota' : 'Bagian' }}</span>
                                </td>
                                <td>{{ $group['owner_number'] ?? '-' }}</td>
                                <td>{{ $group['period'] }}</td>
                                <td class="text-end">{{ $group['count'] }}</td>
                                <td class="text-end">Rp {{ number_format($group['total'], 0, ',', '.') }}</td>
                                <td>
                                    <span class="badge {{ $group['status'] === 'lunas' ? 'bg-success' : 'bg-warning text-dark' }}">
                                        {{ $group['status'] === 'lunas' ? 'Lunas' : 'Belum lunas' }}
                                    </span>
                                </td>
                                <td>{{ $group['settled_at'] ? \Illuminate\Support\Carbon::parse($group['settled_at'])->format('d-m-Y H:i') : '-' }}</td>
                                <td>
                                    <a class="btn btn-sm btn-outline-primary"
                                       href="{{ route('tagihan.detail', ['owner_type' => $group['owner_type'], 'owner_id' => $group['owner_id'], 'period' => $group['period']]) }}">
                                        Detail
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center">Tidak ada tagihan pada filter ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const type = document.getElementById('filter-owner-type');
        const anggota = document.getElementById('filter-anggota');
        const bagian = document.getElementById('filter-bagian');

        function sync() {
            const isBagian = type.value === 'bagian';

            anggota.style.display = isBagian ? 'none' : '';
            anggota.disabled = isBagian;
            bagian.style.display = isBagian ? '' : 'none';
            bagian.disabled = !isBagian;

            // Only the visible owner select carries owner_id, so the form never
            // submits two competing ids.
            if (isBagian) {
                bagian.name = 'owner_id';
                anggota.removeAttribute('name');
            } else {
                anggota.name = 'owner_id';
                bagian.removeAttribute('name');
            }
        }

        type.addEventListener('change', function () {
            anggota.value = '';
            bagian.value = '';
            sync();
        });
        sync();
    });
</script>
@endsection
