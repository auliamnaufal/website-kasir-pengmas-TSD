@php($rp = fn ($n) => number_format((float) $n, 0, ',', '.'))
<div class="card"><div class="card-body">
@forelse($data['categories'] as $category => $lines)
    <h6 class="mt-3">{{ $category }}</h6>
    <div class="table-responsive"><table class="table table-sm table-bordered laporan-table">
        <thead><tr><th rowspan="2">Barang</th><th colspan="3" class="text-center">Sisa Bulan Lalu</th><th colspan="3" class="text-center">Pembelian</th><th colspan="3" class="text-center">Penjualan</th><th colspan="3" class="text-center">Sisa</th><th rowspan="2" class="text-end">Retur Supplier</th><th rowspan="2" class="text-end">Hapus</th><th rowspan="2" class="text-end">Opname</th></tr>
            <tr><th class="text-end">Qty</th><th class="text-end">Harga</th><th class="text-end">Total</th><th class="text-end">Qty</th><th class="text-end">Harga</th><th class="text-end">Total</th><th class="text-end">Qty</th><th class="text-end">Harga</th><th class="text-end">Total</th><th class="text-end">Qty</th><th class="text-end">Harga</th><th class="text-end">Total</th></tr></thead>
        <tbody>@foreach($lines as $r)<tr>
            <td>{{ $r['product']->product_name }}</td>
            <td class="text-end">{{ $r['opening_qty'] }}</td><td class="text-end">{{ $rp($r['opening_qty'] ? $r['opening_value'] / $r['opening_qty'] : 0) }}</td><td class="text-end">{{ $rp($r['opening_value']) }}</td>
            <td class="text-end">{{ $r['buy_qty'] }}</td><td class="text-end">{{ $rp($r['buy_price']) }}</td><td class="text-end">{{ $rp($r['buy_value']) }}</td>
            <td class="text-end">{{ $r['sale_qty'] }}</td><td class="text-end">{{ $rp($r['sale_price']) }}</td><td class="text-end">{{ $rp($r['sale_value']) }}</td>
            <td class="text-end">{{ $r['closing_qty'] }}</td><td class="text-end">{{ $rp($r['closing_price']) }}</td><td class="text-end fw-bold">{{ $rp($r['closing_value']) }}</td>
            <td class="text-end">{{ $rp($r['retur_supplier_value']) }}</td><td class="text-end">{{ $rp($r['hapus_value']) }}</td><td class="text-end">{{ $rp($r['opname_value']) }}</td>
        </tr>@endforeach</tbody>
    </table></div>
@empty<p class="text-muted">Tidak ada pergerakan stok pada periode ini.</p>@endforelse
</div></div>
