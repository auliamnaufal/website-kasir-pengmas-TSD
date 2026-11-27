@extends('layouts.app')

@section('content')
<div class="container-fluid mt-4">
    <div class="card">
        <div class="card-header bg-secondary text-white d-flex justify-content-between">
            <span>Laporan Persediaan Harian — {{ $tanggal->format('d-m-Y') }}</span>
            <div>
                <a href="{{ route('persediaan.harian.export', ['tanggal' => $tanggal->format('Y-m-d')]) }}" class="btn btn-sm btn-light">Export XLSX</a>
                <a href="{{ route('persediaan.rekap') }}" class="btn btn-sm btn-light">Rekap Bulanan</a>
                <button type="button" class="btn btn-sm btn-light" onclick="window.print()">Cetak</button>
            </div>
        </div>
        <div class="card-body">
            <form method="GET" class="row g-2 align-items-end mb-4">
                <div class="col-md-3">
                    <label class="form-label">Tanggal</label>
                    <input type="date" name="tanggal" class="form-control" value="{{ $tanggal->format('Y-m-d') }}">
                </div>
                <div class="col-md-2"><button class="btn btn-primary">Tampilkan</button></div>
            </form>

            <div class="row">
                <div class="col-md-6">
                    <h6>Penjualan per metode</h6>
                    <table class="table table-sm table-bordered">
                        <thead class="bg-light"><tr><th>Metode</th><th class="text-end">Transaksi</th><th class="text-end">Nilai</th></tr></thead>
                        <tbody>
                            @forelse($data['penjualan'] as $line)
                                <tr>
                                    <td>{{ $line->payment_method }}</td>
                                    <td class="text-end">{{ $line->jumlah }}</td>
                                    <td class="text-end">Rp {{ number_format((float) $line->total, 0, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-center">Tidak ada penjualan.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="col-md-6">
                    <h6>Ringkasan</h6>
                    <table class="table table-sm table-bordered">
                        <tbody>
                            <tr><th>Laba (HPP dibekukan)</th><td class="text-end">Rp {{ number_format($data['laba'], 0, ',', '.') }}</td></tr>
                            <tr><th>Tagihan baru</th><td class="text-end">Rp {{ number_format($data['tagihan_baru'], 0, ',', '.') }}</td></tr>
                            <tr><th>Pelunasan</th><td class="text-end">Rp {{ number_format($data['pelunasan'], 0, ',', '.') }}</td></tr>
                            <tr><th>Nilai penghapusan</th><td class="text-end">Rp {{ number_format($data['penghapusan'], 0, ',', '.') }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <h6>Retur</h6>
            <table class="table table-sm table-bordered">
                <thead class="bg-light"><tr><th>Produk</th><th class="text-end">Qty</th><th>Kondisi</th><th class="text-end">Refund</th><th>Alasan</th></tr></thead>
                <tbody>
                    @forelse($data['retur'] as $retur)
                        <tr>
                            <td>{{ $retur->product?->product_name }}</td>
                            <td class="text-end">{{ $retur->qty }}</td>
                            <td>{{ $retur->condition }}</td>
                            <td class="text-end">Rp {{ number_format((float) $retur->refund_amount, 0, ',', '.') }}</td>
                            <td>{{ $retur->reason }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center">Tidak ada retur.</td></tr>
                    @endforelse
                </tbody>
            </table>

            <h6>Barang mendekati/melewati kedaluwarsa</h6>
            <table class="table table-sm table-bordered">
                <thead class="bg-light"><tr><th>Produk</th><th>Batch</th><th>Kedaluwarsa</th><th class="text-end">Sisa</th><th class="text-end">Nilai</th><th class="text-end">Hari tersisa</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse($data['kedaluwarsa'] as $row)
                        <tr>
                            <td>{{ $row['product']?->product_name }}</td>
                            <td>#{{ $row['batch']->id }}</td>
                            <td>{{ $row['batch']->expiry_date?->format('d-m-Y') }}</td>
                            <td class="text-end">{{ $row['batch']->qty_remaining }}</td>
                            <td class="text-end">Rp {{ number_format($row['value'], 0, ',', '.') }}</td>
                            <td class="text-end">{{ $row['days_left'] }}</td>
                            <td>{{ $row['expired'] ? 'Kedaluwarsa' : 'Mendekati' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center">Tidak ada batch mendekati kedaluwarsa.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
