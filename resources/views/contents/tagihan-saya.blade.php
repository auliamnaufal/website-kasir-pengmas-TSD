@extends('layouts.app')

@section('content')
<div class="container-fluid mt-4">
    <div class="card">
        <div class="card-header bg-secondary text-white">
            <h5 class="mb-0">Tagihan Saya</h5>
        </div>
        <div class="card-body">
            @forelse($piutangPerPeriode as $periode => $baris)
                <h6 class="mt-3">Periode {{ $periode }}</h6>
                <div class="table-responsive">
                    <table class="table table-bordered table-sm">
                        <thead class="bg-light">
                            <tr>
                                <th>Tanggal</th>
                                <th>Sumber</th>
                                <th class="text-end">Jumlah</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($baris as $piutang)
                                <tr>
                                    <td>{{ $piutang->created_at?->format('d-m-Y') }}</td>
                                    <td>{{ ['pembelian' => 'Pembelian', 'pinjaman' => 'Angsuran pinjaman', 'kredit' => 'Kredit barang'][$piutang->source_type] ?? $piutang->source_type }}</td>
                                    <td class="text-end">Rp {{ number_format((float) $piutang->amount, 0, ',', '.') }}</td>
                                    <td>{{ $piutang->status === 'lunas' ? 'Lunas' : 'Belum lunas' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <th colspan="2" class="text-end">Total</th>
                                <th class="text-end">Rp {{ number_format((float) $baris->sum('amount'), 0, ',', '.') }}</th>
                                <th></th>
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
