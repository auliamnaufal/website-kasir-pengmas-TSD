@extends('layouts.app')

@section('content')
<div class="container-fluid mt-4">
    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('import_message'))
        <div class="alert alert-info">{{ session('import_message') }}</div>
    @endif
    @if(session('import_catatan') && count(session('import_catatan')))
        <div class="alert alert-warning">
            <strong>Catatan:</strong>
            <ul class="mb-0">
                @foreach(session('import_catatan') as $catatan)
                    <li>{{ $catatan }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if(session('import_errors') && count(session('import_errors')))
        <div class="card mb-4 border-danger">
            <div class="card-header bg-danger text-white d-flex justify-content-between">
                <span>Baris gagal ({{ count(session('import_errors')) }})</span>
                @if(session('import_batch_id'))
                    <a class="btn btn-sm btn-light" href="{{ route('import.errors', session('import_batch_id')) }}">Unduh laporan CSV</a>
                @endif
            </div>
            <div class="card-body">
                <table class="table table-sm table-bordered mb-0">
                    <thead class="bg-light"><tr><th style="width: 100px;">Baris</th><th>Kesalahan</th></tr></thead>
                    <tbody>
                        @foreach(session('import_errors') as $error)
                            <tr>
                                <td>{{ $error['row'] }}</td>
                                <td>{{ implode(' ', $error['messages']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if(session('import_preview'))
        <div class="card mb-4">
            <div class="card-header">Pratinjau (maks. 50 baris, tidak ada data yang ditulis)</div>
            <div class="card-body table-responsive">
                <table class="table table-sm table-bordered">
                    <thead class="bg-light">
                        <tr>
                            @foreach(array_keys(session('import_preview')[0] ?? []) as $key)
                                <th>{{ $key }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach(session('import_preview') as $row)
                            <tr>
                                @foreach($row as $value)
                                    <td>{{ is_array($value) ? implode(',', $value) : ($value ?? '-') }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if(session('import_passwords') && count(session('import_passwords')))
        <div class="card mb-4 border-success">
            <div class="card-header bg-success text-white d-flex justify-content-between">
                <span>Kata sandi sementara (hanya ditampilkan sekali)</span>
                <a class="btn btn-sm btn-light" href="{{ route('import.passwords') }}">Unduh CSV</a>
            </div>
            <div class="card-body">
                <table class="table table-sm table-bordered mb-0">
                    <thead class="bg-light"><tr><th>Nomor anggota</th><th>Nama</th><th>Kata sandi</th></tr></thead>
                    <tbody>
                        @foreach(session('import_passwords') as $password)
                            <tr>
                                <td>{{ $password['nomor_anggota'] }}</td>
                                <td>{{ $password['nama'] }}</td>
                                <td><code>{{ $password['kata_sandi'] }}</code></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="row">
        <div class="col-md-6">
            <div class="card mb-4">
                <div class="card-header d-flex justify-content-between">
                    <span>Import Anggota</span>
                    <a class="btn btn-sm btn-outline-light" href="{{ route('import.template', 'anggota') }}">Template XLSX</a>
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ route('import.anggota') }}" enctype="multipart/form-data">
                        @csrf
                        <div class="mb-2">
                            <label class="form-label">File (XLSX/CSV, maks. 2 MB)</label>
                            <input type="file" name="file" class="form-control" accept=".xlsx,.xls,.csv" required>
                        </div>
                        <p class="text-muted small mb-2">
                            Kolom: nomor_anggota, nama, peran, bagian, jabatan, phone, email, is_active.
                            Baris <code>peran=anggota</code> tidak membuat kata sandi; baris Kasir/Admin mendapat
                            Kata Sandi Sementara. Upsert berdasarkan nomor_anggota.
                        </p>
                        <button name="mode" value="periksa" class="btn btn-outline-primary">Periksa (dry-run)</button>
                        <button name="mode" value="simpan" class="btn btn-primary">Simpan</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card mb-4">
                <div class="card-header d-flex justify-content-between">
                    <span>Import Produk</span>
                    <a class="btn btn-sm btn-outline-light" href="{{ route('import.template', 'produk') }}">Template XLSX</a>
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ route('import.produk') }}" enctype="multipart/form-data">
                        @csrf
                        <div class="mb-2">
                            <label class="form-label">File (XLSX/CSV, maks. 2 MB)</label>
                            <input type="file" name="file" class="form-control" accept=".xlsx,.xls,.csv" required>
                        </div>
                        <p class="text-muted small mb-2">
                            Kolom: nama_produk, kategori, harga_beli, harga_jual, has_expiry, opening_qty, expiry_date, deskripsi.
                            Upsert berdasarkan nama; opening_qty selalu menjadi batch penerimaan baru.
                        </p>
                        <button name="mode" value="periksa" class="btn btn-outline-primary">Periksa (dry-run)</button>
                        <button name="mode" value="simpan" class="btn btn-primary">Simpan</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">Riwayat Import</div>
        <div class="card-body table-responsive">
            <table class="table table-sm table-bordered">
                <thead class="bg-light">
                    <tr>
                        <th>Waktu</th>
                        <th>Jenis</th>
                        <th>Mode</th>
                        <th>File</th>
                        <th class="text-end">Baris</th>
                        <th class="text-end">Gagal</th>
                        <th>Oleh</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($batches as $batch)
                        <tr>
                            <td>{{ $batch->created_at?->format('d-m-Y H:i') }}</td>
                            <td>{{ $batch->type === 'karyawan' ? 'anggota' : $batch->type }}</td>
                            <td>{{ $batch->mode }}</td>
                            <td>{{ $batch->file_name }}</td>
                            <td class="text-end">{{ $batch->total_rows }}</td>
                            <td class="text-end">{{ $batch->failed_rows }}</td>
                            <td>{{ $batch->creator?->name ?? '-' }}</td>
                            <td>
                                @if($batch->failed_rows > 0)
                                    <a href="{{ route('import.errors', $batch) }}">CSV kesalahan</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center">Belum ada import.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
