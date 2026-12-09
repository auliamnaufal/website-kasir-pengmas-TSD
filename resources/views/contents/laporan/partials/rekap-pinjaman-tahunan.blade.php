@php($rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.'))
<div class="card"><div class="card-body">
    <div class="table-responsive"><table class="table table-sm table-bordered laporan-table">
        <thead><tr><th>No</th><th>Anggota</th><th>Kelompok</th><th class="text-end">Pinjaman</th></tr></thead>
        <tbody>@forelse($data['rows'] as $i => $r)<tr><td>{{ $i + 1 }}</td><td>{{ $r['anggota']?->name }}</td><td>{{ $r['kelompok'] }}</td><td class="text-end">{{ $rp($r['jumlah']) }}</td></tr>@empty<tr><td colspan="4" class="text-center">Tidak ada pinjaman.</td></tr>@endforelse</tbody>
        <tfoot><tr><th colspan="3">Total</th><th class="text-end">{{ $rp($data['total']) }}</th></tr></tfoot>
    </table></div>
</div></div>
