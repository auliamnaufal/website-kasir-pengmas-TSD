@extends('layouts.app')

@section('content')
<div class="container-fluid mt-4">
    <div class="card">
        <div class="card-header bg-secondary text-white">
            <h5 class="mb-0">Audit Log</h5>
        </div>
        <div class="card-body">
            <form method="GET" action="{{ route('audit.index') }}" class="row g-2 mb-4">
                <div class="col-md-3">
                    <label class="form-label">Pelaku</label>
                    <select name="actor_id" class="form-control">
                        <option value="">Semua</option>
                        @foreach($actors as $actor)
                            <option value="{{ $actor->user_id }}" @selected(($filters['actor_id'] ?? null) == $actor->user_id)>
                                {{ $actor->name }} ({{ $actor->nomor_anggota ?? '-' }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Aksi</label>
                    <select name="action" class="form-control">
                        <option value="">Semua</option>
                        @foreach($actions as $action)
                            <option value="{{ $action }}" @selected(($filters['action'] ?? null) === $action)>{{ $action }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Entitas</label>
                    <select name="entity_type" class="form-control">
                        <option value="">Semua</option>
                        @foreach($entityTypes as $type)
                            <option value="{{ $type }}" @selected(($filters['entity_type'] ?? null) === $type)>{{ $type }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Dari</label>
                    <input type="date" name="from" class="form-control" value="{{ $filters['from'] ?? '' }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Sampai</label>
                    <input type="date" name="to" class="form-control" value="{{ $filters['to'] ?? '' }}">
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary btn-sm">Terapkan</button>
                    <a href="{{ route('audit.index') }}" class="btn btn-secondary btn-sm">Reset</a>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table table-bordered table-sm">
                    <thead class="bg-light">
                        <tr>
                            <th>Waktu</th>
                            <th>Pelaku</th>
                            <th>Aksi</th>
                            <th>Entitas</th>
                            <th>Sebelum</th>
                            <th>Sesudah</th>
                            <th>IP</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($logs as $log)
                            <tr>
                                <td>{{ $log->created_at?->format('d-m-Y H:i:s') }}</td>
                                <td>{{ $log->actor?->name ?? 'Sistem' }}</td>
                                <td>{{ $log->action }}</td>
                                <td>{{ $log->entity_type }}{{ $log->entity_id ? '#'.$log->entity_id : '' }}</td>
                                <td><code class="small">{{ $log->before ? json_encode($log->before) : '-' }}</code></td>
                                <td><code class="small">{{ $log->after ? json_encode($log->after) : '-' }}</code></td>
                                <td>{{ $log->ip_address ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center">Belum ada catatan audit.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $logs->links() }}
        </div>
    </div>
</div>
@endsection
