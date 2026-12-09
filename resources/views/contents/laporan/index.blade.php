@extends('layouts.app')

@section('content')
<div class="row">
    <div class="col-12 grid-margin">
        <h3 class="text-primary fw-bold mb-1">Laporan</h3>
        <p class="text-muted mb-0">Laporan resmi koperasi dari data aplikasi. Setiap laporan dapat dicetak dan diekspor XLSX.</p>
    </div>

    @foreach (collect($reports)->groupBy(fn ($meta) => $meta[0]) as $unit => $items)
        <div class="col-12 mt-3">
            <h5 class="text-uppercase text-muted">{{ $unit }}</h5>
        </div>
        @foreach ($items as $slug => $meta)
            <div class="col-md-6 col-xl-4 grid-margin stretch-card">
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title mb-2">{{ $meta[1] }}</h5>
                        <a class="btn btn-sm btn-primary" href="{{ route('laporan.show', ['report' => $slug]) }}">Buka</a>
                        <a class="btn btn-sm btn-outline-secondary" href="{{ route('laporan.export', ['report' => $slug]) }}">XLSX</a>
                    </div>
                </div>
            </div>
        @endforeach
    @endforeach
</div>
@endsection
