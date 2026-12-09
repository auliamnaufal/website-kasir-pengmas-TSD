@php($rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.'))
<div class="card"><div class="card-body">
    <table class="table table-sm table-bordered laporan-table">
        <thead><tr><th>Bulan</th><th class="text-end">Penerimaan</th><th class="text-end">Pengeluaran</th><th class="text-end">Saldo</th></tr></thead>
        <tbody><tr><td>Saldo Awal</td><td></td><td></td><td class="text-end">{{ $rp($data['saldo_awal']) }}</td></tr>
        @foreach($data['rows'] as $r)<tr><td>{{ $r['bulan']->translatedFormat('F') }}</td><td class="text-end">{{ $rp($r['masuk']) }}</td><td class="text-end">{{ $rp($r['keluar']) }}</td><td class="text-end fw-bold">{{ $rp($r['saldo']) }}</td></tr>@endforeach</tbody>
    </table>
    <h6>Kas Fisik</h6>
    <p class="mb-1">Total kas fisik: <strong>{{ $rp($data['fisik_total']) }}</strong>; selisih terhadap saldo buku: <strong class="{{ $data['selisih_fisik'] != 0 ? 'text-danger' : '' }}">{{ $rp($data['selisih_fisik']) }}</strong></p>
    <table class="table table-sm table-bordered laporan-table"><thead><tr><th>Tanggal</th><th>Pemegang</th><th class="text-end">Jumlah</th></tr></thead><tbody>@forelse($data['fisik'] as $f)<tr><td>{{ $f->tanggal->format('d/m/Y') }}</td><td>{{ $f->pemegang }}</td><td class="text-end">{{ $rp($f->jumlah) }}</td></tr>@empty<tr><td colspan="3" class="text-center">Belum ada opname kas fisik.</td></tr>@endforelse</tbody></table>
</div></div>
