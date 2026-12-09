@php($rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.'))
<div class="card"><div class="card-body">
    <table class="table table-sm table-bordered laporan-table">
        <thead><tr><th>Kategori</th><th class="text-end">Saldo Awal</th><th class="text-end">Pembelian</th><th class="text-end">Jumlah Stock</th><th class="text-end">HPP</th><th class="text-end">Stock Akhir</th><th class="text-end">Penjualan</th><th class="text-end">Laba</th></tr></thead>
        <tbody>@foreach($data['rows'] as $r)<tr><td>{{ $r['kategori'] }}</td><td class="text-end">{{ $rp($r['opening']) }}</td><td class="text-end">{{ $rp($r['buy']) }}</td><td class="text-end">{{ $rp($r['available']) }}</td><td class="text-end">{{ $rp($r['hpp']) }}</td><td class="text-end">{{ $rp($r['closing']) }}</td><td class="text-end">{{ $rp($r['sales']) }}</td><td class="text-end fw-bold">{{ $rp($r['laba']) }}</td></tr>@endforeach</tbody>
        <tfoot><tr><th>Total</th><th class="text-end">{{ $rp($data['total']['opening']) }}</th><th class="text-end">{{ $rp($data['total']['buy']) }}</th><th class="text-end">{{ $rp($data['total']['available']) }}</th><th class="text-end">{{ $rp($data['total']['hpp']) }}</th><th class="text-end">{{ $rp($data['total']['closing']) }}</th><th class="text-end">{{ $rp($data['total']['sales']) }}</th><th class="text-end">{{ $rp($data['total']['laba']) }}</th></tr></tfoot>
    </table>
    <p class="text-muted small mt-2">HPP periodik = saldo awal + pembelian − stok akhir. Selisih terhadap HPP barang terjual berasal dari retur, penghapusan, dan selisih opname.</p>
</div></div>
