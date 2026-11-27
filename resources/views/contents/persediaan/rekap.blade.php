@extends('layouts.app')

@section('content')
<div class="container-fluid mt-4">
    <div class="card">
        <div class="card-header bg-secondary text-white d-flex justify-content-between">
            <span>Rekap Persediaan — {{ $dari->format('Y-m-d') }} s/d {{ $sampai->format('Y-m-d') }}</span>
            <div>
                <a href="{{ route('persediaan.export', ['dari' => $dari->format('Y-m-d'), 'sampai' => $sampai->format('Y-m-d')]) }}" class="btn btn-sm btn-light">Export XLSX</a>
                <a href="{{ route('persediaan.cetak', ['dari' => $dari->format('Y-m-d'), 'sampai' => $sampai->format('Y-m-d')]) }}" target="_blank" class="btn btn-sm btn-light">Cetak</a>
                <button type="button" class="btn btn-sm btn-light" onclick="window.print()">Cetak Halaman</button>
            </div>
        </div>
        <div class="card-body">
            <form method="GET" class="row g-2 align-items-end mb-2">
                <div class="col-md-2">
                    <label class="form-label">Bulan</label>
                    <input type="month" name="bulan" class="form-control" value="{{ $bulan->format('Y-m') }}">
                </div>
                <div class="col-md-2"><button class="btn btn-primary">Tampilkan Bulan</button></div>
            </form>
            <form method="GET" class="row g-2 align-items-end mb-4">
                <div class="col-md-2">
                    <label class="form-label">Dari</label>
                    <input type="date" name="dari" class="form-control" value="{{ request('dari', $dari->format('Y-m-d')) }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Sampai</label>
                    <input type="date" name="sampai" class="form-control" value="{{ request('sampai', $sampai->format('Y-m-d')) }}">
                </div>
                <div class="col-md-2"><button class="btn btn-outline-primary">Tampilkan Rentang</button></div>
            </form>

            <h6>Ringkasan</h6>
            <table class="table table-sm table-bordered mb-4">
                <tbody>
                    <tr><th>Nilai stok awal</th><td class="text-end">Rp {{ number_format($data['opening_value'], 0, ',', '.') }}</td></tr>
                    <tr><th>Masuk</th><td class="text-end">Rp {{ number_format($data['masuk'], 0, ',', '.') }}</td></tr>
                    <tr><th>Keluar</th><td class="text-end">Rp {{ number_format($data['keluar'], 0, ',', '.') }}</td></tr>
                    <tr><th>Retur anggota</th><td class="text-end">Rp {{ number_format($data['retur_value'], 0, ',', '.') }}</td></tr>
                    <tr><th>Retur supplier</th><td class="text-end">Rp {{ number_format($data['supplier_value'], 0, ',', '.') }}</td></tr>
                    <tr><th>Penyesuaian opname</th><td class="text-end">Rp {{ number_format($data['opname_value'], 0, ',', '.') }}</td></tr>
                    <tr><th>Penghapusan</th><td class="text-end">Rp {{ number_format($data['penghapusan'], 0, ',', '.') }}</td></tr>
                    <tr><th>Kerugian</th><td class="text-end">Rp {{ number_format($data['kerugian'], 0, ',', '.') }}</td></tr>
                    <tr><th>Nilai stok akhir</th><td class="text-end">Rp {{ number_format($data['akhir_value'], 0, ',', '.') }}</td></tr>
                </tbody>
            </table>

            <h6>Per produk</h6>
            <table class="table table-sm table-bordered">
                <thead class="bg-light">
                    <tr>
                        <th>Produk</th>
                        <th class="text-end">Stok awal qty</th>
                        <th class="text-end">Stok awal (Rp)</th>
                        <th class="text-end">Masuk qty</th>
                        <th class="text-end">Masuk (Rp)</th>
                        <th class="text-end">Keluar qty</th>
                        <th class="text-end">Keluar (Rp)</th>
                        <th class="text-end">Retur qty</th>
                        <th class="text-end">Retur (Rp)</th>
                        <th class="text-end">Retur supplier qty</th>
                        <th class="text-end">Opname qty</th>
                        <th class="text-end">Penghapusan qty</th>
                        <th class="text-end">Stok fisik</th>
                        <th class="text-end">Stok layak jual</th>
                        <th class="text-end">Stok akhir (Rp)</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($data['per_product'] as $line)
                        <tr>
                            <td>{{ $line['product']->product_name }}</td>
                            <td class="text-end">{{ $line['opening_qty'] }}</td>
                            <td class="text-end">{{ number_format($line['opening_value'], 0, ',', '.') }}</td>
                            <td class="text-end">{{ $line['masuk_qty'] }}</td>
                            <td class="text-end">{{ number_format($line['masuk'], 0, ',', '.') }}</td>
                            <td class="text-end">{{ $line['keluar_qty'] }}</td>
                            <td class="text-end">{{ number_format($line['keluar'], 0, ',', '.') }}</td>
                            <td class="text-end">{{ $line['retur_qty'] }}</td>
                            <td class="text-end">{{ number_format($line['retur'], 0, ',', '.') }}</td>
                            <td class="text-end">{{ $line['supplier_qty'] }}</td>
                            <td class="text-end">{{ $line['opname_qty'] }}</td>
                            <td class="text-end">{{ $line['hapus_qty'] }}</td>
                            <td class="text-end">{{ $line['fisik_qty'] }}</td>
                            <td class="text-end">{{ $line['akhir_qty'] }}</td>
                            <td class="text-end">{{ number_format($line['akhir_value'], 0, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="15" class="text-center">Tidak ada pergerakan stok.</td></tr>
                    @endforelse
                </tbody>
            </table>

            <h6>Kedaluwarsa</h6>
            <table class="table table-sm table-bordered">
                <thead class="bg-light"><tr><th>Produk</th><th>Batch</th><th>Kedaluwarsa</th><th class="text-end">Sisa</th><th class="text-end">Nilai</th><th class="text-end">Hari tersisa</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse($data['kedaluwarsa'] as $row)
                        <tr>
                            <td>{{ $row['product']?->product_name }}</td>
                            <td>#{{ $row['batch']->id }}</td>
                            <td>{{ $row['batch']->expiry_date?->format('d-m-Y') }}</td>
                            <td class="text-end">{{ $row['remaining'] }}</td>
                            <td class="text-end">Rp {{ number_format($row['value'], 0, ',', '.') }}</td>
                            <td class="text-end">{{ $row['days_left'] }}</td>
                            <td>{{ $row['expired'] ? 'Kedaluwarsa' : 'Mendekati' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center">Tidak ada batch mendekati kedaluwarsa.</td></tr>
                    @endforelse
                </tbody>
            </table>

            <h6>Retur</h6>
            <table class="table table-sm table-bordered">
                <thead class="bg-light"><tr><th>Tanggal</th><th>Produk</th><th class="text-end">Qty</th><th>Jenis</th><th>Kondisi</th><th class="text-end">Nilai</th><th>Dampak tagihan</th><th>Alasan</th></tr></thead>
                <tbody>
                    @forelse($data['retur'] as $retur)
                        <tr>
                            <td>{{ $retur->occurred_at?->format('d-m-Y') }}</td>
                            <td>{{ $retur->product?->product_name }}</td>
                            <td class="text-end">{{ $retur->qty }}</td>
                            <td>{{ ucfirst($retur->type) }}</td>
                            <td>{{ $retur->condition }}</td>
                            <td class="text-end">Rp {{ number_format((float) $retur->refund_amount, 0, ',', '.') }}</td>
                            <td>
                                @if($retur->piutang)
                                    Rp {{ number_format((float) $retur->piutang->amount, 0, ',', '.') }} ({{ $retur->piutang->period }})
                                @else
                                    -
                                @endif
                            </td>
                            <td>{{ $retur->reason }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center">Tidak ada retur.</td></tr>
                    @endforelse
                </tbody>
            </table>

            <h6>Kerugian</h6>
            <table class="table table-sm table-bordered">
                <thead class="bg-light"><tr><th>Tanggal</th><th>Produk</th><th>Kategori</th><th class="text-end">Qty</th><th class="text-end">Nilai</th><th>Alasan</th></tr></thead>
                <tbody>
                    @forelse($data['kerugian_detail'] as $loss)
                        <tr>
                            <td>{{ \Illuminate\Support\Carbon::parse($loss['tanggal'])->format('d-m-Y') }}</td>
                            <td>{{ $loss['product'] }}</td>
                            <td>{{ $loss['kategori'] ?? '-' }}</td>
                            <td class="text-end">{{ $loss['qty'] }}</td>
                            <td class="text-end">Rp {{ number_format($loss['nilai'], 0, ',', '.') }}</td>
                            <td>{{ $loss['alasan'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center">Tidak ada kerugian persediaan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
