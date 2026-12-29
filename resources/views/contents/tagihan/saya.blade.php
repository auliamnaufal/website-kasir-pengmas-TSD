@extends('layouts.app')

@section('content')
<div class="container-fluid mt-4">
    <div class="card">
        <div class="card-header bg-secondary text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Tagihan Saya</h5>
            <button type="button" class="btn btn-sm btn-light" onclick="window.print()">Cetak</button>
        </div>
        <div class="card-body">
            @if(session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif

            <p class="text-muted">
                Tagihan belanja potong gaji Anda. Periode berjalan: <strong>{{ $periodeSekarang }}</strong>
                (tanggal 16 bulan sebelumnya sampai tanggal 15).
            </p>

            <div class="table-responsive">
                <table class="table table-bordered table-sm align-middle">
                    <thead class="bg-light">
                        <tr>
                            <th>Periode</th>
                            <th class="text-end">Jumlah belanja</th>
                            <th class="text-end">Total</th>
                            <th>Status</th>
                            <th>Tanggal pelunasan</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($groups as $group)
                            <tr>
                                <td>{{ $group['period'] }}</td>
                                <td class="text-end">{{ $group['count'] }}</td>
                                <td class="text-end">Rp {{ number_format($group['total'], 0, ',', '.') }}</td>
                                <td>
                                    <span class="badge {{ $group['status'] === 'lunas' ? 'bg-success' : 'bg-warning text-dark' }}">
                                        {{ $group['status'] === 'lunas' ? 'Lunas' : 'Belum lunas' }}
                                    </span>
                                </td>
                                <td>{{ $group['settled_at'] ? \Illuminate\Support\Carbon::parse($group['settled_at'])->format('d-m-Y H:i') : '-' }}</td>
                                <td>
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('tagihan-saya.show', $group['period']) }}">Detail</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center">Belum ada tagihan.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
