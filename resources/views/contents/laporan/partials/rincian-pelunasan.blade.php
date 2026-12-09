@php($rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.'))
<div class="card"><div class="card-body">
@foreach($data['blok'] as $blok)
    <h6 class="mt-3">{{ $blok['bulan']->translatedFormat('F') }} — {{ $rp($blok['total']) }}</h6>
    <table class="table table-sm table-bordered laporan-table">
        <thead><tr><th>No</th><th>Nama</th><th class="text-end">Pokok</th><th class="text-end">Bunga</th><th class="text-end">Total</th></tr></thead>
        <tbody>@forelse($blok['rows'] as $i => $r)<tr><td>{{ $i + 1 }}</td><td>{{ $r['anggota']?->name }}</td><td class="text-end">{{ $rp($r['pokok']) }}</td><td class="text-end">{{ $rp($r['bunga']) }}</td><td class="text-end">{{ $rp($r['total']) }}</td></tr>@empty<tr><td colspan="5" class="text-center text-muted">-</td></tr>@endforelse</tbody>
    </table>
@endforeach
</div></div>
