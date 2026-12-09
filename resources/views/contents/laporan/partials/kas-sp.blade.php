@php($rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.'))
<div class="card"><div class="card-body">
    <h6>Kas Masuk</h6>
    <div class="table-responsive"><table class="table table-sm table-bordered laporan-table">
        <thead><tr><th>Bulan</th>@foreach(\App\Services\LaporanTemplateService::KAS_MASUK as $label)<th class="text-end">{{ $label }}</th>@endforeach<th class="text-end">Jumlah</th></tr></thead>
        <tbody>@foreach($data['masuk'] as $m => $r)<tr><td>{{ \Carbon\Carbon::create($data['tahun'], $m, 1)->translatedFormat('F') }}</td>@foreach($r as $v)<td class="text-end">{{ $rp($v) }}</td>@endforeach<td class="text-end fw-bold">{{ $rp(array_sum($r)) }}</td></tr>@endforeach</tbody>
        <tfoot><tr><th>Total</th>@foreach(array_keys(\App\Services\LaporanTemplateService::KAS_MASUK) as $k)<th class="text-end">{{ $rp(collect($data['masuk'])->sum($k)) }}</th>@endforeach<th class="text-end">{{ $rp($data['total_masuk']) }}</th></tr></tfoot>
    </table></div>
    <table class="table table-sm table-bordered laporan-table mt-2"><thead><tr><th>Bulan</th><th class="text-end">Nilai untuk Pajak</th></tr></thead><tbody>@foreach($data['pajak_bulan'] as $m => $v)<tr><td>{{ \Carbon\Carbon::create($data['tahun'], $m, 1)->translatedFormat('F') }}</td><td class="text-end">{{ $rp($v) }}</td></tr>@endforeach</tbody></table>
    <h6 class="mt-4">Kas Keluar</h6>
    <div class="table-responsive"><table class="table table-sm table-bordered laporan-table">
        <thead><tr><th>Bulan</th>@foreach(\App\Services\LaporanTemplateService::KAS_KELUAR as $label)<th class="text-end">{{ $label }}</th>@endforeach<th class="text-end">Jumlah</th></tr></thead>
        <tbody>@foreach($data['keluar'] as $m => $r)<tr><td>{{ \Carbon\Carbon::create($data['tahun'], $m, 1)->translatedFormat('F') }}</td>@foreach($r as $v)<td class="text-end">{{ $rp($v) }}</td>@endforeach<td class="text-end fw-bold">{{ $rp(array_sum($r)) }}</td></tr>@endforeach</tbody>
        <tfoot><tr><th>Total</th>@foreach(array_keys(\App\Services\LaporanTemplateService::KAS_KELUAR) as $k)<th class="text-end">{{ $rp(collect($data['keluar'])->sum($k)) }}</th>@endforeach<th class="text-end">{{ $rp($data['total_keluar']) }}</th></tr></tfoot>
    </table></div>
</div></div>
