@extends('layouts.app')
@section('content')
<div class="row">
    <div class="col-md-6 grid-margin stretch-card"><div class="card"><div class="card-body">
        <h4 class="card-title">Kas Keluar Simpan Pinjam</h4>
        <form method="POST" action="{{ route('kas.pengeluaran') }}" class="row g-2">
            @csrf
            <div class="col-6"><select name="kategori" class="form-select">@foreach($kategori as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
            <div class="col-6"><input type="number" name="amount" class="form-control" placeholder="Jumlah" min="1" required></div>
            <div class="col-6"><input type="date" name="occurred_at" class="form-control" value="{{ now()->toDateString() }}" required></div>
            <div class="col-6"><input name="note" class="form-control" placeholder="Keterangan"></div>
            <div class="col-6"><select name="user_id" class="form-select"><option value="">Anggota (untuk pengembalian simpanan)</option>@foreach($users as $u)<option value="{{ $u->user_id }}">{{ $u->name }}</option>@endforeach</select></div>
            <div class="col-6"><select name="jenis_simpanan" class="form-select"><option value="sukarela">Sukarela</option><option value="wajib">Wajib</option></select></div>
            <div class="col-12"><button class="btn btn-primary">Catat Kas Keluar</button></div>
        </form>
        <hr>
        <h5>Penerimaan Lain-lain</h5>
        <form method="POST" action="{{ route('kas.penerimaan') }}" class="row g-2">
            @csrf
            <div class="col-6"><select name="kategori" class="form-select"><option value="penerimaan_lain">Penerimaan Lain-lain</option></select></div>
            <div class="col-6"><input type="number" name="amount" class="form-control" placeholder="Jumlah" min="1" required></div>
            <div class="col-6"><input type="date" name="occurred_at" class="form-control" value="{{ now()->toDateString() }}" required></div>
            <div class="col-6"><input name="note" class="form-control" placeholder="Keterangan"></div>
            <div class="col-12"><button class="btn btn-success">Catat Penerimaan</button></div>
        </form>
    </div></div></div>

    <div class="col-md-6 grid-margin stretch-card"><div class="card"><div class="card-body">
        <h4 class="card-title">Saldo Awal dan Kas Fisik</h4>
        <form method="POST" action="{{ route('kas.saldo') }}" class="row g-2 mb-3">
            @csrf
            <div class="col-4"><input type="number" name="tahun" class="form-control" value="{{ now()->year }}" required></div>
            <div class="col-6"><input type="number" name="jumlah" class="form-control" placeholder="Saldo awal" required></div>
            <div class="col-2"><button class="btn btn-primary w-100">Set</button></div>
        </form>
        <form method="POST" action="{{ route('kas.fisik') }}" class="row g-2">
            @csrf
            <div class="col-4"><input type="date" name="tanggal" class="form-control" value="{{ now()->toDateString() }}" required></div>
            <div class="col-4"><input name="pemegang" class="form-control" placeholder="Pemegang" required></div>
            <div class="col-4"><input type="number" name="jumlah" class="form-control" placeholder="Jumlah" required></div>
            <div class="col-12"><button class="btn btn-primary">Catat Kas Fisik</button></div>
        </form>
        <hr>
        <h5>Impor Rekap Kas Historis</h5>
        <form method="POST" action="{{ route('kas.impor-historis') }}" enctype="multipart/form-data" class="row g-2">
            @csrf
            <div class="col-9"><input type="file" name="file" class="form-control" accept=".xlsx,.csv,.txt" required></div>
            <div class="col-3"><button class="btn btn-outline-primary w-100">Impor</button></div>
            <div class="col-12"><small class="text-muted">Kolom: bulan (YYYY-MM), kategori, arah (masuk/keluar), jumlah.</small></div>
        </form>
        <form method="POST" action="{{ route('kas.impor-pinjaman') }}" enctype="multipart/form-data" class="row g-2 mt-2">
            @csrf
            <input type="hidden" name="preview" value="1">
            <div class="col-9"><input type="file" name="file" class="form-control" accept=".xlsx,.csv,.txt" required></div>
            <div class="col-3"><button class="btn btn-outline-primary w-100">Pratinjau Saldo Pinjaman</button></div>
            <div class="col-12"><small class="text-muted">Kolom: nomor_anggota, pokok, tenor, bunga_persen, angsuran_ke, tanggal_mulai, metode_bayar.</small></div>
        </form>
        <h6 class="mt-3">Riwayat Kas Fisik</h6>
        <table class="table table-sm"><tbody>@foreach($fisik as $f)<tr><td>{{ $f->tanggal->format('d/m/Y') }}</td><td>{{ $f->pemegang }}</td><td class="text-end">Rp {{ number_format($f->jumlah,0,',','.') }}</td></tr>@endforeach</tbody></table>
    </div></div></div>

    <div class="col-12 grid-margin stretch-card"><div class="card"><div class="card-body">
        <h4 class="card-title">100 Entri Kas Simpan Pinjam Terakhir</h4>
        <table class="table table-sm"><thead><tr><th>Tanggal</th><th>Arah</th><th>Kategori</th><th class="text-end">Jumlah</th><th>Keterangan</th><th></th></tr></thead><tbody>
        @foreach($entries as $e)<tr><td>{{ $e->occurred_at->format('d/m/Y') }}</td><td>{{ $e->arah }}</td><td>{{ $e->kategori }}</td><td class="text-end">{{ number_format($e->amount,0,',','.') }}</td><td>{{ $e->note }}</td><td>@if($e->source_type === 'manual')<form method="POST" action="{{ route('kas.balik', $e) }}">@csrf<button class="btn btn-sm btn-outline-danger">Balik</button></form>@endif</td></tr>@endforeach
        </tbody></table>
    </div></div></div>
</div>
@endsection
