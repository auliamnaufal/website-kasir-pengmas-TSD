@php($rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.'))
<div class="card"><div class="card-body">
    <p class="text-muted">Jendela {{ $data['dari']->format('d/m/Y') }} – {{ $data['sampai']->format('d/m/Y') }}.</p>
    <div class="table-responsive"><table class="table table-sm table-bordered laporan-table">
        <thead><tr><th>Anggota</th>@for($d = 1; $d <= 31; $d++)<th class="text-end">{{ $d }}</th>@endfor<th class="text-end">Total</th></tr></thead>
        <tbody>@forelse($data['rows'] as $r)<tr><td>{{ $r['user']?->name }}</td>@for($d = 1; $d <= 31; $d++)@php($cell = $r['days'][$d] ?? [])<td class="text-end">@if(collect($cell)->except('items')->sum() != 0){{ $rp(collect($cell)->except('items')->sum()) }}<br><small>{{ collect($cell['items'] ?? [])->join(', ') }}</small>@endif</td>@endfor<td class="text-end fw-bold">{{ $rp($r['total']) }}</td></tr>@empty<tr><td colspan="33" class="text-center">Tidak ada tagihan.</td></tr>@endforelse</tbody>
    </table></div>
</div></div>
