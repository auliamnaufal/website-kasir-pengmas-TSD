@extends('layouts.app')

@section('content')
<div class="container-fluid mt-4">
    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <div class="card">
        <div class="card-header bg-secondary text-white">
            <h5 class="mb-0">Bagian</h5>
        </div>
        <div class="card-body">
            <form action="{{ route('bagian.store') }}" method="POST" class="row g-2 mb-4">
                @csrf
                <div class="col-md-4">
                    <input type="text" name="nama" class="form-control" placeholder="Nama bagian baru" value="{{ old('nama') }}" required>
                </div>
                <div class="col-md-3"><select name="induk_id" class="form-select"><option value="">Tanpa induk</option>@foreach($indukOptions as $opt)<option value="{{ $opt->id }}">{{ $opt->nama }}</option>@endforeach</select></div>
                <div class="col-md-3"><select name="kepala_user_id" class="form-select"><option value="">Kepala Bagian</option>@foreach($userOptions as $u)<option value="{{ $u->user_id }}">{{ $u->name }}</option>@endforeach</select></div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary">Tambah Bagian</button>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table table-bordered table-striped">
                    <thead class="bg-light">
                        <tr>
                            <th>Nama</th>
                            <th>Induk</th>
                            <th>Kepala Bagian</th>
                            <th>Jumlah Akun</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($bagians as $bagian)
                            @php($formId = 'bagianForm'.$bagian->id)
                            <tr>
                                <td><input type="text" form="{{ $formId }}" name="nama" class="form-control" value="{{ $bagian->nama }}" required></td>
                                <td>
                                    <select form="{{ $formId }}" name="induk_id" class="form-select">
                                        <option value="">-</option>
                                        @foreach($indukOptions as $opt)
                                            @if($opt->id !== $bagian->id)
                                                <option value="{{ $opt->id }}" @selected($bagian->induk_id === $opt->id)>{{ $opt->nama }}</option>
                                            @endif
                                        @endforeach
                                    </select>
                                </td>
                                <td>
                                    <select form="{{ $formId }}" name="kepala_user_id" class="form-select">
                                        <option value="">-</option>
                                        @foreach($userOptions as $u)
                                            <option value="{{ $u->user_id }}" @selected($bagian->kepala_user_id === $u->user_id)>{{ $u->name }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td>{{ $bagian->anggota_count }}</td>
                                <td>
                                    <input type="hidden" form="{{ $formId }}" name="is_active" value="0">
                                    <input type="checkbox" form="{{ $formId }}" name="is_active" value="1" class="form-check-input" @checked($bagian->is_active)>
                                    {{ $bagian->is_active ? 'Aktif' : 'Nonaktif' }}
                                </td>
                                <td>
                                    <form id="{{ $formId }}" action="{{ route('bagian.update', $bagian->id) }}" method="POST">
                                        @csrf
                                        @method('PUT')
                                        <button type="submit" class="btn btn-primary btn-sm">Simpan</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center">Belum ada bagian.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
