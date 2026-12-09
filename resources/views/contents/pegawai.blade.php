@extends('layouts.app')

@section('content')
<div class="container-fluid mt-4">
    <div class="row">
        <div class="col-12">
            <div class="card mt-4">
                <div class="card-header bg-secondary text-white d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">Data Anggota</h5>
                    @if(Auth::user()->role === 'admin')
                        <a href="{{ route('karyawan.create') }}" class="btn btn-primary btn-sm">Tambah Anggota</a>
                    @endif
                </div>
                <div class="card-body">
                    @if(session('success'))
                        <div id="successMessage" class="alert alert-success">
                            {{ session('success') }}
                            @if(session('temporary_password'))
                                <div class="mt-2"><strong>Catat sekarang, kata sandi ini tidak ditampilkan lagi.</strong></div>
                            @endif
                        </div>
                    @endif

                    @if($errors->any())
                        <div class="alert alert-danger">{{ $errors->first() }}</div>
                    @endif

                    @if($karyawans->isEmpty())
                        <p class="text-center">Belum ada akun.</p>
                    @else
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped">
                            <thead class="bg-light">
                                <tr>
                                    <th>No</th>
                                    <th>Nomor Anggota</th>
                                    <th>Nama</th>
                                    <th>Peran</th>
                                    <th>Email</th>
                                    <th>Telepon</th>
                                    <th>Bagian</th>
                                    <th>Jabatan</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($karyawans as $index => $karyawan)
                                    <tr>
                                        <td>{{ $index + 1 }}</td>
                                        <td>{{ $karyawan->nomor_anggota ?? '-' }}</td>
                                        <td>{{ $karyawan->name }}</td>
                                        <td>{{ ucfirst($karyawan->role) }}</td>
                                        <td>{{ $karyawan->email ?? '-' }}</td>
                                        <td>{{ $karyawan->phone ?? '-' }}</td>
                                        <td>{{ $karyawan->bagian?->nama ?? '-' }}</td>
                                        <td>{{ $karyawan->jabatan ?? '-' }}</td>
                                        <td>
                                            <span class="badge {{ $karyawan->is_active ? 'bg-success' : 'bg-secondary' }}">
                                                {{ $karyawan->is_active ? 'Aktif' : 'Nonaktif' }}
                                            </span>
                                        </td>
                                        <td>
                                            @if(Auth::user()->role === 'admin')
                                                <button class="btn btn-primary btn-sm" data-bs-toggle="modal"
                                                    data-bs-target="#editModal{{ $karyawan->user_id }}">Edit</button>

                                                @if(in_array($karyawan->role, \App\Models\User::LOGIN_ROLES, true))
                                                <form action="{{ route('karyawan.reset-password', $karyawan->user_id) }}" method="POST"
                                                    class="d-inline" onsubmit="return confirm('Reset kata sandi {{ $karyawan->name }}?')">
                                                    @csrf
                                                    <button type="submit" class="btn btn-warning btn-sm">Reset Sandi</button>
                                                </form>
                                                @endif

                                                @if($karyawan->is_active && $karyawan->user_id !== Auth::id())
                                                    <form action="{{ route('karyawan.nonaktifkan', $karyawan->user_id) }}" method="POST"
                                                        class="d-inline" onsubmit="return confirm('Nonaktifkan akun {{ $karyawan->name }}?')">
                                                        @csrf
                                                        @method('PATCH')
                                                        <button type="submit" class="btn btn-danger btn-sm">Nonaktifkan</button>
                                                    </form>
                                                @endif
                                            @else
                                                <span class="text-muted">Baca saja</span>
                                            @endif
                                        </td>
                                    </tr>

                                    @if(Auth::user()->role === 'admin')
                                    <div class="modal fade" id="editModal{{ $karyawan->user_id }}" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog">
                                            <form action="{{ route('karyawan.update', $karyawan->user_id) }}" method="POST">
                                                @csrf
                                                @method('PUT')
                                                <div class="modal-content">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title">Edit Akun</h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <div class="mb-3">
                                                            <label class="form-label">Nomor Anggota</label>
                                                            <input type="text" class="form-control" value="{{ $karyawan->nomor_anggota }}" disabled>
                                                            <small class="text-muted">Nomor anggota tidak dapat diubah.</small>
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">Nama</label>
                                                            <input type="text" name="name" class="form-control" value="{{ $karyawan->name }}" required>
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">Peran</label>
                                                            <select name="role" class="form-control" required>
                                                                @foreach(\App\Models\User::ROLES as $role)
                                                                    <option value="{{ $role }}" @selected($karyawan->role === $role)>{{ ucfirst($role) }}</option>
                                                                @endforeach
                                                            </select>
                                                            <small class="text-muted">
                                                                Mengubah peran menjadi Kasir/Admin membuat Kata Sandi Sementara;
                                                                mengubah ke Anggota menghapus akses login.
                                                            </small>
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">Email (opsional)</label>
                                                            <input type="email" name="email" class="form-control" value="{{ $karyawan->email }}">
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">Telepon (opsional)</label>
                                                            <input type="text" name="phone" class="form-control" value="{{ $karyawan->phone }}">
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">Bagian</label>
                                                            <select name="bagian_id" class="form-control">
                                                                <option value="">-</option>
                                                                @foreach($bagians as $bagian)
                                                                    <option value="{{ $bagian->id }}" @selected($karyawan->bagian_id === $bagian->id)>{{ $bagian->nama }}</option>
                                                                @endforeach
                                                            </select>
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">Kelompok Penagihan</label>
                                                            <select name="kelompok_penagihan" class="form-control">
                                                                @foreach(\App\Models\User::KELOMPOK_PENAGIHAN as $k => $v)
                                                                    <option value="{{ $k }}" @selected($karyawan->kelompok_penagihan === $k)>{{ $v }}</option>
                                                                @endforeach
                                                            </select>
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">Jabatan</label>
                                                            <select name="jabatan" class="form-control">
                                                                <option value="">-</option>
                                                                @foreach($jabatanConfigs as $config)
                                                                    <option value="{{ $config->jabatan }}" @selected($karyawan->jabatan === $config->jabatan)>{{ $config->jabatan }}</option>
                                                                @endforeach
                                                            </select>
                                                        </div>
                                                        <div class="form-check">
                                                            <input type="checkbox" name="is_active" value="1" class="form-check-input"
                                                                id="active{{ $karyawan->user_id }}" @checked($karyawan->is_active)>
                                                            <label class="form-check-label" for="active{{ $karyawan->user_id }}">Aktif</label>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="submit" class="btn btn-primary">Simpan</button>
                                                    </div>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                    @endif
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

@section('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const successMessage = document.getElementById('successMessage');
    if (successMessage) {
        setTimeout(() => successMessage.style.display = 'none', 5000);
    }
});
</script>
@endsection

@endsection
