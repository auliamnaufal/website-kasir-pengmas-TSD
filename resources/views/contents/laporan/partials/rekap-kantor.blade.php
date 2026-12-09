@php($rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.'))
<div class="card"><div class="card-body">
    <h5 class="text-center">REKAPITULASI BIAYA FOTOCOPY DAN PERMINTAAN BARANG</h5>
    <p class="text-center">{{ \App\Models\Pengaturan::nilai('nama_instansi') }} — {{ $data['bulan']->translatedFormat('F Y') }}</p>
    <table class="table table-sm table-bordered laporan-table">
        <thead><tr><th>No</th><th>Bagian</th><th class="text-end">Fotocopy</th><th class="text-end">Barang Konsumsi</th><th class="text-end">ATK/Materai/Prangko</th><th class="text-end">Total</th></tr></thead>
        <tbody>@foreach($data['rows'] as $i => $r)<tr><td>{{ $i + 1 }}</td><td>{{ $r['bagian']->nama }}@if($r['anak']->count())<small class="text-muted"> (termasuk {{ $r['anak']->pluck('nama')->join(', ') }})</small>@endif</td><td class="text-end">{{ $rp($r['fotocopy']) }}</td><td class="text-end">{{ $rp($r['konsumsi']) }}</td><td class="text-end">{{ $rp($r['atk']) }}</td><td class="text-end fw-bold">{{ $rp($r['total']) }}</td></tr>@endforeach</tbody>
        <tfoot><tr><th colspan="5">Total</th><th class="text-end">{{ $rp($data['total']) }}</th></tr></tfoot>
    </table>
    <div class="row mt-4"><div class="col-6 text-center">Bendahara Pertokoan<br><br><br>{{ \App\Models\Pengaturan::nilai('bendahara_pertokoan', '____________________') }}</div><div class="col-6 text-center">Administrator Pertokoan<br><br><br>{{ \App\Models\Pengaturan::nilai('administrator_pertokoan', '____________________') }}</div></div>
</div></div>
