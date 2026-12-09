@php($rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.'))
<div class="card"><div class="card-body">
    <table class="table table-sm table-bordered laporan-table">
        <thead><tr><th>Bulan</th><th class="text-end">Peminjam</th><th class="text-end">Pinjaman</th><th class="text-end">Administrasi 1%</th><th class="text-end">Sukarela 2%</th></tr></thead>
        <tbody>@foreach($data['rows'] as $r)<tr><td>{{ $r['bulan']->translatedFormat('F') }}</td><td class="text-end">{{ $r['peminjam'] }}</td><td class="text-end">{{ $rp($r['pinjaman']) }}</td><td class="text-end">{{ $rp($r['administrasi']) }}</td><td class="text-end">{{ $rp($r['sukarela']) }}</td></tr>@endforeach</tbody>
        <tfoot><tr><th>Total</th><th></th><th class="text-end">{{ $rp($data['total']) }}</th><th colspan="2" class="text-end">Selisih: {{ $rp($data['selisih']) }}</th></tr></tfoot>
    </table>
</div></div>
