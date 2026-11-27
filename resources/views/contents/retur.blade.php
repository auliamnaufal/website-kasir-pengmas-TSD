@extends('layouts.app')

@section('content')
<div class="container-fluid mt-4">
    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <div class="row">
        <div class="col-md-6">
            <div class="card mb-4">
                <div class="card-header">Retur Anggota</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('retur.anggota') }}">
                        @csrf
                        <div class="mb-2">
                            <label class="form-label">Baris penjualan</label>
                            <select name="order_detail_id" class="form-select" required>
                                <option value="">-- Pilih baris penjualan --</option>
                                @foreach($details as $detail)
                                    <option value="{{ $detail->order_detail_id }}">
                                        #{{ $detail->order_detail_id }} — {{ $detail->product?->product_name }} x{{ $detail->quantity }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Batch asal (opsional)</label>
                            <select name="batch_id" class="form-select">
                                <option value="">Pakai alokasi pertama</option>
                                @foreach($batches as $batch)
                                    <option value="{{ $batch->id }}">
                                        Batch #{{ $batch->id }} — {{ $batch->product?->product_name }} (sisa {{ $batch->qty_remaining }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Jumlah</label>
                            <input type="number" name="qty" min="1" class="form-control" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Kondisi</label>
                            <select name="condition" class="form-select">
                                <option value="layak_jual">Layak jual (kembali ke stok)</option>
                                <option value="tidak_layak">Tidak layak (kerugian)</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Nominal refund (opsional)</label>
                            <input type="number" step="0.01" min="0" name="refund_amount" class="form-control">
                            <small class="text-muted">Kosongkan untuk qty x harga jual.</small>
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Alasan (wajib)</label>
                            <input type="text" name="reason" maxlength="255" class="form-control" required>
                        </div>
                        <button class="btn btn-primary">Simpan Retur Anggota</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card mb-4">
                <div class="card-header">Retur Supplier</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('retur.supplier') }}">
                        @csrf
                        <div class="mb-2">
                            <label class="form-label">Batch</label>
                            <select name="batch_id" class="form-select" required>
                                <option value="">-- Pilih batch --</option>
                                @foreach($batches as $batch)
                                    <option value="{{ $batch->id }}">
                                        Batch #{{ $batch->id }} — {{ $batch->product?->product_name }} (sisa {{ $batch->qty_remaining }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Jumlah</label>
                            <input type="number" name="qty" min="1" class="form-control" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Kondisi</label>
                            <select name="condition" class="form-select">
                                <option value="tidak_layak">Tidak layak</option>
                                <option value="layak_jual">Layak jual</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Referensi credit note</label>
                            <input type="text" name="credit_note_ref" maxlength="255" class="form-control">
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Alasan (wajib)</label>
                            <input type="text" name="reason" maxlength="255" class="form-control" required>
                        </div>
                        <button class="btn btn-primary">Simpan Retur Supplier</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">Riwayat Retur</div>
        <div class="card-body table-responsive">
            <table class="table table-sm table-bordered">
                <thead class="bg-light">
                    <tr>
                        <th>Tanggal</th>
                        <th>Jenis</th>
                        <th>Produk</th>
                        <th class="text-end">Qty</th>
                        <th>Kondisi</th>
                        <th>Refund</th>
                        <th>Kasir</th>
                        <th>Alasan</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($returns as $return)
                        <tr>
                            <td>{{ $return->occurred_at?->format('d-m-Y H:i') }}</td>
                            <td>{{ ucfirst($return->type) }}</td>
                            <td>{{ $return->product?->product_name }}</td>
                            <td class="text-end">{{ $return->qty }}</td>
                            <td>{{ $return->condition === 'layak_jual' ? 'Layak jual' : 'Tidak layak' }}</td>
                            <td>Rp {{ number_format((float) $return->refund_amount, 0, ',', '.') }}</td>
                            <td>{{ $return->creator?->name ?? '-' }}</td>
                            <td>{{ $return->reason }}</td>
                            <td>
                                @if($return->cancelled_at)
                                    <span class="badge bg-secondary">Dibatalkan</span>
                                @else
                                    <span class="badge bg-success">Aktif</span>
                                @endif
                            </td>
                            <td>
                                @if(! $return->cancelled_at && auth()->user()->role === 'admin')
                                    <form method="POST" action="{{ route('retur.batalkan', $return) }}" onsubmit="return confirm('Batalkan retur ini?')">
                                        @csrf
                                        <input type="text" name="reason" class="form-control form-control-sm mb-1" placeholder="Alasan pembatalan" required>
                                        <button class="btn btn-sm btn-outline-danger">Batalkan</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="text-center">Belum ada retur.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
