@php($rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.'))
<div class="card"><div class="card-body">
    <h5 class="text-center">BIAYA FOTOCOPY DAN PERMINTAAN BARANG</h5>
    <p class="mb-1"><strong>BAGIAN:</strong> {{ $data['bagian']->nama }}</p>
    <p><strong>PERIODE:</strong> {{ $data['bulan']->translatedFormat('F Y') }}</p>
    @foreach(['fotocopy' => 'Fotocopy', 'konsumsi' => 'Barang Konsumsi', 'atk' => 'ATK, Materai, Prangko, dll'] as $key => $label)
        <h6 class="mt-4">{{ $label }}</h6>
        <table class="table table-sm table-bordered laporan-table">
            <thead><tr><th>Tanggal</th><th>Peminta</th><th>Barang</th><th class="text-end">Qty</th><th class="text-end">Harga</th><th class="text-end">Total</th><th>Kode</th><th>Keterangan</th><th>TTD</th></tr></thead>
            <tbody>@forelse($data['sections'][$key] as $r)<tr><td>{{ $r['tanggal']?->format('d-m-Y') }}</td><td>{{ $r['peminta'] }}</td><td>{{ $r['barang'] }}</td><td class="text-end">{{ $r['qty'] }}</td><td class="text-end">{{ $rp($r['harga']) }}</td><td class="text-end">{{ $rp($r['total']) }}</td><td>{{ $r['kode'] }}</td><td>{{ $r['keterangan'] }}</td><td></td></tr>@empty<tr><td colspan="9" class="text-center text-muted">-</td></tr>@endforelse</tbody>
            <tfoot><tr><th colspan="5">Subtotal</th><th class="text-end">{{ $rp($data['totals'][$key]) }}</th><th colspan="2"></th></tr>
                <tr><td colspan="5">Bulan lalu / Kenaikan</td><td class="text-end">{{ $rp($data['prev'][$key]) }} / {{ $rp($data['delta'][$key]) }}</td><td colspan="2"></td></tr></tfoot>
        </table>
    @endforeach
    <div class="row mt-4"><div class="col-6 text-center">Mengetahui,<br>Kepala Bagian {{ $data['bagian']->nama }}<br><br><br>{{ $data['bagian']->kepala?->name ?? '____________________' }}</div><div class="col-6 text-center">{{ \App\Models\Pengaturan::nilai('kota', 'Gresik') }}, {{ now()->translatedFormat('d F Y') }}<br>Dibuat oleh,<br><br><br>{{ \App\Models\Pengaturan::nilai('administrator_pertokoan', '____________________') }}</div></div>
</div></div>
