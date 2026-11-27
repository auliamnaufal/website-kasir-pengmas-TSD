@extends('layouts.app')

@section('content')
<div class="container-fluid mt-4">
    <div class="card">
        <div class="card-header bg-secondary text-white">Opname Persediaan</div>
        <div class="card-body">
            @if(session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            <form method="POST" action="{{ route('opname.store') }}" class="row g-2 align-items-end mb-4">
                @csrf
                <div class="col-md-3">
                    <label class="form-label">Periode opname</label>
                    <input type="month" name="period" class="form-control" value="{{ $periodeSekarang }}" required>
                </div>
                <div class="col-md-3">
                    <button class="btn btn-primary">Buat Draft Opname</button>
                </div>
            </form>

            <table class="table table-bordered table-sm">
                <thead class="bg-light">
                    <tr>
                        <th>Periode</th>
                        <th>Status</th>
                        <th class="text-end">Jumlah baris</th>
                        <th>Dibuat</th>
                        <th>Oleh</th>
                        <th>Disetujui</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($opnames as $opname)
                        <tr>
                            <td>{{ $opname->period }}</td>
                            <td>
                                <span class="badge {{ $opname->status === 'approved' ? 'bg-success' : 'bg-warning text-dark' }}">
                                    {{ $opname->status === 'approved' ? 'Disetujui' : 'Draft' }}
                                </span>
                            </td>
                            <td class="text-end">{{ $opname->lines_count }}</td>
                            <td>{{ $opname->created_at?->format('d-m-Y H:i') }}</td>
                            <td>{{ $opname->creator?->name ?? '-' }}</td>
                            <td>{{ $opname->approved_at?->format('d-m-Y H:i') ?? '-' }}</td>
                            <td><a class="btn btn-sm btn-outline-primary" href="{{ route('opname.show', $opname) }}">Buka</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center">Belum ada opname.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
