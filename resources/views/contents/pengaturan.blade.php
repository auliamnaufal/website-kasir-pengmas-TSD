@extends('layouts.app')
@section('content')
<div class="row">
    <div class="col-md-6 grid-margin stretch-card"><div class="card"><div class="card-body">
        <h4 class="card-title">Identitas dan Penandatangan Laporan</h4>
        <form method="POST" action="{{ route('pengaturan.update') }}">
            @csrf @method('PUT')
            @foreach(['nama_instansi' => 'Nama Instansi', 'nama_koperasi' => 'Nama Koperasi', 'kota' => 'Kota', 'ketua' => 'Ketua', 'bendahara_sp' => 'Bendahara Simpan Pinjam', 'bendahara_pertokoan' => 'Bendahara Pertokoan', 'administrator_pertokoan' => 'Administrator Pertokoan'] as $key => $label)
                <div class="mb-2"><label class="form-label">{{ $label }}</label><input class="form-control" name="{{ $key }}" value="{{ $pengaturan[$key]->nilai ?? '' }}"></div>
            @endforeach
            <button class="btn btn-primary">Simpan</button>
        </form>
    </div></div></div>

    <div class="col-md-6 grid-margin stretch-card"><div class="card"><div class="card-body">
        <h4 class="card-title">Mata Anggaran</h4>
        <form method="POST" action="{{ route('pengaturan.mata-anggaran.store') }}" class="row g-2 mb-3">
            @csrf
            <div class="col-3"><input name="kode" class="form-control" placeholder="Kode" required></div>
            <div class="col-5"><input name="nama" class="form-control" placeholder="Nama" required></div>
            <div class="col-2"><input name="kelompok" class="form-control" placeholder="Kelompok"></div>
            <div class="col-2"><button class="btn btn-primary w-100">Tambah</button></div>
        </form>
        <table class="table table-sm"><thead><tr><th>Kode</th><th>Nama</th><th>Kelompok</th><th>Aktif</th></tr></thead><tbody>
        @foreach($anggaran as $a)
            <tr><td colspan="4">
                <form method="POST" action="{{ route('pengaturan.mata-anggaran.update', $a) }}" class="row g-1">
                    @csrf @method('PUT')
                    <div class="col-3"><input name="kode" class="form-control form-control-sm" value="{{ $a->kode }}"></div>
                    <div class="col-5"><input name="nama" class="form-control form-control-sm" value="{{ $a->nama }}"></div>
                    <div class="col-2"><input name="kelompok" class="form-control form-control-sm" value="{{ $a->kelompok }}"></div>
                    <div class="col-1"><input type="checkbox" name="is_active" value="1" @checked($a->is_active)></div>
                    <div class="col-1"><button class="btn btn-sm btn-primary">OK</button></div>
                </form>
            </td></tr>
        @endforeach
        </tbody></table>
    </div></div></div>
</div>
@endsection
