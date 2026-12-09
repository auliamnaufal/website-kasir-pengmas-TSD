@php($rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.'))
<div class="card"><div class="card-body">
@if(!$data['opname'])
    <p class="text-muted">Belum ada Opname disetujui untuk periode {{ $data['bulan']->format('Y-m') }}.</p>
@else
    <h6>STOCK OPNAME PER {{ $data['bulan']->copy()->endOfMonth()->format('d F Y') }}</h6>
    <table class="table table-sm table-bordered laporan-table">
        <thead><tr><th>Nama Barang</th><th class="text-end">Harga Beli</th><th class="text-end">Harga Jual</th><th class="text-end">Sisa Stock</th></tr></thead>
        <tbody>@foreach($data['rows'] as $r)<tr><td>{{ $r['product']?->product_name }}</td><td class="text-end">{{ $rp($r['harga_beli']) }}</td><td class="text-end">{{ $rp($r['harga_jual']) }}</td><td class="text-end">{{ $r['qty'] }}</td></tr>@endforeach</tbody>
    </table>
    <p class="text-muted small">*stok ini akan disinkronkan dengan realita barang di toko.</p>
@endif
</div></div>
