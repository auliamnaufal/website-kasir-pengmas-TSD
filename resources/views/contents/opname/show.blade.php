@extends('layouts.app')

@section('content')
<div class="container-fluid mt-4">
    <div class="card">
        <div class="card-header bg-secondary text-white d-flex justify-content-between">
            <span>Opname {{ $opname->period }} — {{ $opname->status === 'approved' ? 'Disetujui' : 'Draft' }} · Dibuat oleh {{ $opname->creator?->name ?? '-' }}</span>
            <div>
                @if($opname->status === 'approved' && auth()->user()->role === 'admin')
                    <a href="{{ route('opname.export', $opname) }}" class="btn btn-sm btn-light">Export XLSX</a>
                    <a href="{{ route('opname.cetak', $opname) }}" target="_blank" class="btn btn-sm btn-light">Cetak</a>
                @endif
                <a href="{{ route('opname.index') }}" class="btn btn-sm btn-light">Kembali</a>
            </div>
        </div>
        <div class="card-body">
            @if(session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if($errors->any())
                <div class="alert alert-danger">{{ $errors->first() }}</div>
            @endif

            <form method="POST" action="{{ route('opname.hitung', $opname) }}">
                @csrf
                <div class="table-responsive">
                    <table class="table table-sm table-bordered">
                        <thead class="bg-light">
                            <tr>
                                <th>Produk</th>
                                <th>Batch</th>
                                <th class="text-end">Stok sistem</th>
                                <th class="text-end">Hasil hitung</th>
                                <th class="text-end">Selisih</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($opname->lines as $line)
                                <tr>
                                    <td>{{ $line->product?->product_name }}</td>
                                    <td>{{ $line->batch_id ? '#'.$line->batch_id : '-' }}</td>
                                    <td class="text-end">{{ $line->system_qty }}</td>
                                    <td class="text-end" style="width: 160px;">
                                        @if($opname->status === 'draft')
                                            <input type="number" min="0" name="counts[{{ $line->id }}]" value="{{ $line->counted_qty }}" class="form-control form-control-sm text-end">
                                        @else
                                            {{ $line->counted_qty }}
                                        @endif
                                    </td>
                                    <td class="text-end">{{ $line->difference }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if($opname->status === 'draft')
                    <button type="submit" class="btn btn-primary">Simpan Draft Hitung</button>
                @endif
            </form>

            @if($opname->status === 'draft' && auth()->user()->role === 'admin')
                <form method="POST" action="{{ route('opname.setujui', $opname) }}" class="mt-3" onsubmit="return confirm('Setujui opname dan posting seluruh selisih?')">
                    @csrf
                    <button class="btn btn-success">Setujui &amp; Posting Selisih</button>
                </form>
            @endif
        </div>
    </div>
</div>
@endsection
