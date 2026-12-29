@extends('layouts.app')

@section('content')
<div class="container-fluid mt-4">
    <div class="card">
        <div class="card-header bg-secondary text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Detail Tagihan — {{ $ownerLabel }} ({{ $period }})</h5>
            <div>
                <a href="{{ route('tagihan.cetak', ['owner_type' => $ownerType, 'owner_id' => $ownerId, 'period' => $period]) }}" class="btn btn-sm btn-light" target="_blank">Cetak Tagihan</a>
                <button type="button" class="btn btn-sm btn-light" onclick="window.print()">Cetak Halaman</button>
                <a href="{{ route('tagihan.index', ['period' => $period, 'owner_type' => $ownerType, 'owner_id' => $ownerId]) }}" class="btn btn-sm btn-light">Kembali</a>
            </div>
        </div>
        <div class="card-body">
            @if(session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if($errors->any())
                <div class="alert alert-danger">{{ $errors->first() }}</div>
            @endif

            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <span class="badge {{ $status === 'lunas' ? 'bg-success' : 'bg-warning text-dark' }}">
                        {{ $status === 'lunas' ? 'Lunas' : 'Belum lunas' }}
                    </span>
                    <span class="ms-2">Total: <strong>Rp {{ number_format($total, 0, ',', '.') }}</strong></span>
                </div>
            </div>

            @if($ownerType === 'bagian' && $kantorReport)
                @include('contents.laporan.partials.tagihan-kantor', ['data' => $kantorReport])
            @else
                <div class="table-responsive">
                    <table class="table table-bordered table-sm align-middle">
                        <thead class="bg-light">
                            <tr>
                                <th>Tanggal</th>
                                <th>Sumber</th>
                                <th>Keterangan</th>
                                <th>Kasir</th>
                                <th>Peminta</th>
                                <th class="text-end">Jumlah</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($rows as $row)
                                @php($piutang = $row['piutang'])
                                <tr>
                                    <td>{{ $piutang->created_at?->format('d-m-Y H:i') }}</td>
                                    <td>{{ $piutang->sourceLabel() }}</td>
                                    <td>{{ $piutang->keterangan ?? '-' }}</td>
                                    <td>{{ $row['order']?->creator?->name ?? '-' }}</td>
                                    <td>{{ $row['peminta'] ?? $row['order']?->diminta_oleh ?? '-' }}</td>
                                    <td class="text-end">Rp {{ number_format((float) $piutang->amount, 0, ',', '.') }}</td>
                                    <td>{{ $piutang->status === 'lunas' ? 'Lunas' : 'Belum lunas' }}</td>
                                </tr>
                                @if($row['items']->isNotEmpty())
                                    <tr>
                                        <td colspan="7" class="p-0">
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
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center">Tidak ada baris tagihan.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @endif

            @if($status === 'belum_lunas')
                <div class="row mt-4 d-print-none">
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">Catat Pelunasan</div>
                            <div class="card-body">
                                <form method="POST" action="{{ route('tagihan.pelunasan') }}">
                                    @csrf
                                    <input type="hidden" name="owner_type" value="{{ $ownerType }}">
                                    <input type="hidden" name="owner_id" value="{{ $ownerId }}">
                                    <input type="hidden" name="period" value="{{ $period }}">
                                    <div class="mb-2">
                                        <label class="form-label">Metode</label>
                                        <select name="method" class="form-select" required>
                                            <option value="tunai">Tunai (membuat kas masuk)</option>
                                            <option value="transfer">Transfer (tanpa kas tunai)</option>
                                            <option value="potong_gaji">Potong Gaji (tanpa kas)</option>
                                        </select>
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label">Tanggal bayar</label>
                                        <input type="date" name="paid_at" value="{{ now()->format('Y-m-d') }}" class="form-control">
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label">Catatan</label>
                                        <input type="text" name="note" class="form-control" maxlength="255">
                                    </div>
                                    <button type="submit" class="btn btn-success" onclick="return confirm('Tandai seluruh tagihan periode ini lunas?')">
                                        Tandai Lunas
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>

                    @if(auth()->user()->role === 'admin')
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header">Koreksi / Penyesuaian</div>
                                <div class="card-body">
                                    <form method="POST" action="{{ route('tagihan.penyesuaian') }}">
                                        @csrf
                                        <input type="hidden" name="owner_type" value="{{ $ownerType }}">
                                        <input type="hidden" name="owner_id" value="{{ $ownerId }}">
                                        <input type="hidden" name="period" value="{{ $period }}">
                                        <div class="mb-2">
                                            <label class="form-label">Nominal (boleh negatif)</label>
                                            <input type="number" step="0.01" name="amount" class="form-control" required>
                                        </div>
                                        <div class="mb-2">
                                            <label class="form-label">Keterangan (wajib)</label>
                                            <input type="text" name="keterangan" class="form-control" maxlength="255" required>
                                        </div>
                                        <button type="submit" class="btn btn-warning">Simpan Penyesuaian</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
