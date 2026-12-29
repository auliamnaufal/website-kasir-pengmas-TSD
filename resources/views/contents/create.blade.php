@extends('layouts.app')

@section('content')
<div class="container mt-5">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header bg-primary text-white text-center">
                    <h4 class="mb-0">Tambah Anggota</h4>
                </div>
                <div class="card-body">
                    <form action="{{ route('karyawan.store') }}" method="POST">
                        @csrf

                        <div class="form-group mb-3">
                            <label for="nomor_anggota" class="form-label">NDP (Nomor Daftar Pegawai)</label>
                            <input type="text" name="nomor_anggota" class="form-control @error('nomor_anggota') is-invalid @enderror"
                                id="nomor_anggota" value="{{ old('nomor_anggota') }}" required>
                            <small class="text-muted">Dipakai untuk login dan tidak dapat diubah setelah akun dibuat.</small>
                            @error('nomor_anggota')
                                <span class="invalid-feedback" role="alert">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="form-group mb-3">
                            <label for="name" class="form-label">Nama</label>
                            <input type="text" name="name" class="form-control @error('name') is-invalid @enderror" id="name" value="{{ old('name') }}" required>
                            @error('name')
                                <span class="invalid-feedback" role="alert">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="form-group mb-3">
                            <label for="role" class="form-label">Peran</label>
                            <select name="role" class="form-control @error('role') is-invalid @enderror" id="role">
                                @foreach(\App\Models\User::ROLES as $role)
                                    <option value="{{ $role }}" @selected(old('role', 'anggota') === $role)>{{ ucfirst($role) }}</option>
                                @endforeach
                            </select>
                            @error('role')
                                <span class="invalid-feedback" role="alert">{{ $message }}</span>
                            @enderror
                            <small class="text-muted">
                                Semua peran mendapat Kata Sandi Sementara yang ditampilkan sekali setelah disimpan.
                                Anggota hanya dapat melihat tagihannya sendiri.
                            </small>
                        </div>

                        <div class="form-group mb-3">
                            <label for="email" class="form-label">Email (opsional)</label>
                            <input type="email" name="email" class="form-control @error('email') is-invalid @enderror" id="email" value="{{ old('email') }}">
                            @error('email')
                                <span class="invalid-feedback" role="alert">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="form-group mb-3">
                            <label for="phone" class="form-label">Telepon (opsional)</label>
                            <input type="text" name="phone" class="form-control @error('phone') is-invalid @enderror" id="phone" value="{{ old('phone') }}">
                            @error('phone')
                                <span class="invalid-feedback" role="alert">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="form-group mb-3">
                            <label for="bagian_id" class="form-label">Bagian</label>
                            <select name="bagian_id" class="form-control @error('bagian_id') is-invalid @enderror" id="bagian_id">
                                <option value="">-</option>
                                @foreach($bagians as $bagian)
                                    <option value="{{ $bagian->id }}" @selected(old('bagian_id') == $bagian->id)>{{ $bagian->nama }}</option>
                                @endforeach
                            </select>
                            @error('bagian_id')
                                <span class="invalid-feedback" role="alert">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="form-group mb-3">
                            <label class="form-label">Kelompok Penagihan</label>
                            <select name="kelompok_penagihan" class="form-control">
                                @foreach(\App\Models\User::KELOMPOK_PENAGIHAN as $k => $v)
                                    <option value="{{ $k }}" @selected(old('kelompok_penagihan', 'pegawai_pdam') === $k)>{{ $v }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group mb-3">
                            <label for="jabatan" class="form-label">Jabatan</label>
                            <select name="jabatan" class="form-control @error('jabatan') is-invalid @enderror" id="jabatan">
                                <option value="">-</option>
                                @foreach($jabatanConfigs as $config)
                                    <option value="{{ $config->jabatan }}" @selected(old('jabatan') === $config->jabatan)>{{ $config->jabatan }}</option>
                                @endforeach
                            </select>
                            @error('jabatan')
                                <span class="invalid-feedback" role="alert">{{ $message }}</span>
                            @enderror
                        </div>

                        <input type="hidden" name="is_active" value="0">
                        <div class="form-check mb-3">
                            <input type="checkbox" name="is_active" value="1" class="form-check-input" id="is_active" checked>
                            <label class="form-check-label" for="is_active">Aktif</label>
                        </div>

                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-primary">Simpan</button>
                            <a href="{{ route('karyawan.index') }}" class="btn btn-secondary">Batal</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
