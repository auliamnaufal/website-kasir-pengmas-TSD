@extends('layouts.app')

@section('content')
<div class="container-fluid mt-4">
    <div class="card">
        <div class="card-header bg-secondary text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Detail Tagihan Saya — {{ $period }}</h5>
            <div>
                <button type="button" class="btn btn-sm btn-light" onclick="window.print()">Cetak</button>
                <a href="{{ route('tagihan-saya') }}" class="btn btn-sm btn-light">Kembali</a>
            </div>
        </div>
        <div class="card-body">
            <div class="mb-3">
                <span class="badge {{ $status === 'lunas' ? 'bg-success' : 'bg-warning text-dark' }}">
                    {{ $status === 'lunas' ? 'Lunas' : 'Belum lunas' }}
                </span>
                <span class="ms-2">Total: <strong>Rp {{ number_format($total, 0, ',', '.') }}</strong></span>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered table-sm align-middle">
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
                        @foreach($rows as $row)
                            @php($piutang = $row['piutang'])
                            <tr>
                                <td>{{ $piutang->created_at?->format('d-m-Y H:i') }}</td>
                                <td>{{ $piutang->sourceLabel() }}</td>
                                <td>{{ $piutang->keterangan ?? '-' }}</td>
                                <td class="text-end">Rp {{ number_format((float) $piutang->amount, 0, ',', '.') }}</td>
                                <td>{{ $piutang->status === 'lunas' ? 'Lunas' : 'Belum lunas' }}</td>
                            </tr>
                            @if($row['items']->isNotEmpty())
                                <tr>
                                    <td colspan="5" class="p-0">
                                        <table class="table table-sm mb-0">
                                            <thead class="bg-light">
                                                <tr>
                                                    <th>Barang</th>
                                                    <th class="text-end">Qty</th>
                                                    <th class="text-end">Harga</th>
                                                    <th class="text-end">Total</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach($row['items'] as $item)
                                                    <tr>
                                                        <td>{{ $item->product?->product_name ?? $item->product_id }}</td>
                                                        <td class="text-end">{{ $item->quantity }}</td>
                                                        <td class="text-end">Rp {{ number_format((float) $item->unit_price, 0, ',', '.') }}</td>
                                                        <td class="text-end">Rp {{ number_format((float) $item->unit_price * $item->quantity, 0, ',', '.') }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
