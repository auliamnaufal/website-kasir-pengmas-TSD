@php($rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.'))
<div class="card"><div class="card-body">
    <table class="table table-sm table-bordered laporan-table">
        <thead><tr><th>Bagian</th>@foreach($data['anggaran'] as $a)<th class="text-end">{{ $a->kode }}</th>@endforeach<th class="text-end">Jumlah</th><th class="text-end">Kroscek</th></tr></thead>
        <tbody>@foreach($data['rows'] as $r)<tr><td>{{ $r['bagian']->nama }}</td>@foreach($data['anggaran'] as $a)<td class="text-end">{{ $rp($r['values'][$a->kode] ?? 0) }}</td>@endforeach<td class="text-end fw-bold">{{ $rp($r['total']) }}</td><td class="text-end {{ $r['kroscek'] != 0 ? 'text-danger' : '' }}">{{ $rp($r['kroscek']) }}</td></tr>@endforeach</tbody>
    </table>
</div></div>
