@extends('layouts.app')

@section('content')
<div class="container-fluid mt-4">
    <div class="card">
        <div class="card-header bg-secondary text-white">
            <h5 class="mb-0">Tagihan Saya</h5>
        </div>
        <div class="card-body">
            @forelse($piutangPerPeriode as $periode => $baris)
                @php($semuaLunas = $baris->every(fn ($p) => $p->status === 'lunas'))
                <div class="d-flex justify-content-between align-items-center mt-3">
                    <h6 class="mb-0">Periode {{ $periode }}</h6>
                    <span class="badge {{ $semuaLunas ? 'bg-success' : 'bg-warning text-dark' }}">
                        {{ $semuaLunas ? 'Lunas' : 'Belum lunas' }}
                    </span>
                </div>
                <div class="table-responsive">
                    <table class="table table-bordered table-sm">
                        <thead class="bg-light">
                            <tr>
                                <th>Tanggal</th>
                                <th>Sumber</th>
                                <th>Keterangan</th>
                                <th class="text-end">Jumlah</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($baris as $piutang)
                                <tr>
                                    <td>{{ $piutang->created_at?->format('d-m-Y') }}</td>
                                    <td>{{ $piutang->sourceLabel() }}</td>
                                    <td>{{ $piutang->keterangan ?? '-' }}</td>
                                    <td class="text-end">Rp {{ number_format((float) $piutang->amount, 0, ',', '.') }}</td>
                                    <td>{{ $piutang->status === 'lunas' ? 'Lunas' : 'Belum lunas' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <th colspan="3" class="text-end">Total</th>
                                <th class="text-end">Rp {{ number_format((float) $baris->sum('amount'), 0, ',', '.') }}</th>
                                <th>
                                    @if($semuaLunas && $baris->max('settled_at'))
                                        {{ \Illuminate\Support\Carbon::parse($baris->max('settled_at'))->format('d-m-Y') }}
                                    @endif
                                </th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @empty
                <p class="text-center mb-0">Tidak ada tagihan.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
