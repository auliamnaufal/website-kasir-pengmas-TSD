@php($rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.'))
<div class="card"><div class="card-body">
    <p class="text-muted">Jendela {{ $data['dari']->format('d/m/Y') }} – {{ $data['sampai']->format('d/m/Y') }}. Total tagihan {{ $rp($data['total_tagihan']) }}, pembayaran {{ $rp($data['total_pembayaran']) }}, sisa {{ $rp($data['total_sisa']) }}.</p>
    <table class="table table-sm table-bordered laporan-table">
        <thead><tr><th>Anggota</th><th class="text-end">Tagihan</th><th class="text-end">Pembayaran</th><th class="text-end">Sisa</th><th>Metode</th></tr></thead>
        <tbody>@forelse($data['rows'] as $r)<tr><td>{{ $r['anggota']?->name }}</td><td class="text-end">{{ $rp($r['tagihan']) }}</td><td class="text-end">{{ $rp($r['pembayaran']) }}</td><td class="text-end">{{ $rp($r['sisa']) }}</td><td>{{ $r['metode'] }}</td></tr>@empty<tr><td colspan="5" class="text-center">Tidak ada tagihan.</td></tr>@endforelse</tbody>
    </table>
    <h6>Penerimaan per Sumber</h6>
    <table class="table table-sm table-bordered laporan-table"><thead><tr><th>Sumber</th><th class="text-end">Jumlah</th></tr></thead><tbody>@foreach($data['per_sumber'] as $s => $v)<tr><td>{{ $s }}</td><td class="text-end">{{ $rp($v) }}</td></tr>@endforeach</tbody></table>
</div></div>
