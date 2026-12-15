@extends('layouts.app')

@section('content')
@php
    $annual = in_array($report, ['rekap-pinjaman-tahunan', 'rekap-pinjaman', 'rincian-pinjaman', 'rincian-pelunasan', 'kas-sp', 'mutasi-kas'], true);
    $query = ['report' => $report] + ($annual ? ['tahun' => $tahun] : ['bulan' => $bulan->format('Y-m')]);
    if (in_array($report, ['tagihan-kantor'], true)) { $query['bagian_id'] = request('bagian_id'); }
    if (in_array($report, ['tagihan-karyawan'], true)) { $query['user_id'] = request('user_id'); }
@endphp
<div class="row">
    <div class="col-12 grid-margin">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h3 class="text-primary fw-bold mb-1">{{ $meta[1] }}</h3>
                <div class="text-muted">{{ $meta[0] }}</div>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('laporan.index') }}" class="btn btn-light btn-sm">Kembali</a>
                <a href="{{ route('laporan.export', $query) }}" class="btn btn-outline-primary btn-sm">Export XLSX</a>
                <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">Cetak</button>
            </div>
        </div>
    </div>

    <div class="col-12 mb-3">
        <form method="GET" action="{{ route('laporan.show', ['report' => $report]) }}" class="row g-2 align-items-end">
            @if ($annual)
                <div class="col-md-2">
                    <label class="form-label">Tahun</label>
                    <input type="number" name="tahun" min="2000" max="2100" class="form-control" value="{{ $tahun }}">
                </div>
            @else
                <div class="col-md-2">
                    <label class="form-label">Bulan</label>
                    <input type="month" name="bulan" class="form-control" value="{{ $bulan->format('Y-m') }}">
                </div>
            @endif
            @if ($report === 'tagihan-kantor')
                <div class="col-md-3">
                    <label class="form-label">Bagian</label>
                    <select name="bagian_id" class="form-select">
                        @foreach ($bagianOptions as $bagian)
                            <option value="{{ $bagian->id }}" @selected((int) request('bagian_id', ($bagianOptions->firstWhere('induk_id', '!=', null)?->id ?? $bagianOptions->first()?->id)) === $bagian->id)>{{ $bagian->nama }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            @if ($report === 'tagihan-karyawan')
                <div class="col-md-3">
                    <label class="form-label">Anggota</label>
                    <select name="user_id" class="form-select">
                        @php($defaultUser = $userOptions->firstWhere('role', 'anggota')?->user_id ?? $userOptions->first()?->user_id)
                        @foreach ($userOptions as $user)
                            <option value="{{ $user->user_id }}" @selected((int) request('user_id', $defaultUser) === $user->user_id)>{{ $user->nomor_anggota }} — {{ $user->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="col-md-2"><button class="btn btn-primary">Tampilkan</button></div>
        </form>
    </div>

    <div class="col-12">
        @include('contents.laporan.partials.'.$report)
    </div>
</div>
@endsection

@section('styles')
<style>
    @media print {
        #sidebar, .navbar, .btn, form { display: none !important; }
        .card { border: 0 !important; box-shadow: none !important; }
        body { background: #fff !important; }
    }
    .laporan-table th, .laporan-table td { font-size: 12px; padding: 4px 5px; }
    .laporan-table th { background: #f1f3f5; }
</style>
@endsection
