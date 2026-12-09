@php($rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.'))
<div class="card"><div class="card-body">
@foreach($data['blok'] as $blok)
    <h6 class="mt-3">{{ $blok['bulan']->translatedFormat('F') }} — {{ $rp($blok['total']) }}</h6>
    <table class="table table-sm table-bordered laporan-table">
        <thead><tr><th>No</th><th>Nama</th><th class="text-end">Pinjaman</th></tr></thead>
        <tbody>@forelse($blok['rows'] as $i => $p)<tr><td>{{ $i + 1 }}</td><td>{{ $p->user?->name }}</td><td class="text-end">{{ $rp($p->pokok) }}</td></tr>@empty<tr><td colspan="3" class="text-center text-muted">-</td></tr>@endforelse</tbody>
    </table>
@endforeach
</div></div>
