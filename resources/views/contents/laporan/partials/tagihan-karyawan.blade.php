@php($rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.'))
<div class="card"><div class="card-body">
    <div class="text-end mb-2"><a class="btn btn-sm btn-outline-primary" target="_blank" href="{{ route('laporan.tagihan-perorangan.cetak', ['bulan' => $data['bulan']->format('Y-m')]) }}">Cetak Semua Anggota</a></div>
    <h5 class="text-center">TAGIHAN KARYAWAN</h5>
    <p class="text-center">{{ $data['bulan']->translatedFormat('F Y') }} — {{ $data['user']->nomor_anggota }} {{ $data['user']->name }}</p>
    <table class="table table-sm table-bordered laporan-table">
        <thead><tr><th>Tanggal</th><th>Nama Barang</th><th>Jenis</th><th class="text-end">Jumlah</th><th class="text-end">Pembayaran</th><th class="text-end">Sisa</th></tr></thead>
        <tbody><tr><td></td><td colspan="4">Sisa Bulan Kemarin</td><td class="text-end">{{ $rp($data['opening']) }}</td></tr>
        @foreach($data['rows'] as $r)<tr><td>{{ $r['tanggal']?->format('d-m-Y') }}</td><td>{{ $r['barang'] }}</td><td>{{ $r['jenis'] }}</td><td class="text-end">{{ $r['jumlah'] ? $rp($r['jumlah']) : '-' }}</td><td class="text-end">{{ $r['pembayaran'] ? $rp($r['pembayaran']) : '-' }}</td><td class="text-end">{{ $rp($r['sisa']) }}</td></tr>@endforeach</tbody>
        <tfoot><tr><th colspan="4">Total</th><th class="text-end">{{ $rp($data['pembayaran']) }}</th><th class="text-end">{{ $rp($data['sisa']) }}</th></tr></tfoot>
    </table>
</div></div>
