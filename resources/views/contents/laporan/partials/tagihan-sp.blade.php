@php($rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.'))
<div class="card"><div class="card-body">
    <div class="row mb-3">
        <div class="col-md-3"><small>Total Simpan Pinjam</small><h5>{{ $rp($data['total']) }}</h5></div>
        <div class="col-md-3"><small>Bayar Sendiri</small><h5>{{ $rp($data['bayar_sendiri']) }}</h5></div>
        <div class="col-md-3"><small>Potong Karyawan Koperasi</small><h5>{{ $rp($data['potong_koperasi']) }}</h5></div>
        <div class="col-md-3"><small>Jumlah Terima</small><h5>{{ $rp($data['jumlah_terima']) }}</h5></div>
        <div class="col-md-3"><small>Potong Capeg PDAM</small><h5>{{ $rp($data['potong_capeg']) }}</h5></div>
        <div class="col-md-3"><small>Selisih dengan Bulan Lalu</small><h5 class="{{ $data['delta_total'] < 0 ? 'text-danger' : '' }}">{{ $rp($data['delta_total']) }}</h5></div>
    </div>
    <div class="table-responsive"><table class="table table-sm table-bordered laporan-table">
        <thead><tr><th>No</th><th>Anggota</th><th>Pinjaman Baru</th><th class="text-end">Pokok</th><th class="text-end">Sisa Bulan Ini</th><th class="text-end">Sisa Bulan Lalu</th><th class="text-end">Simp. Pokok</th><th class="text-end">Simp. Wajib</th><th class="text-end">Bunga</th><th class="text-end">Angsuran</th><th class="text-end">Jumlah</th><th>Ke</th><th>Lama</th><th>Sisa</th><th>Metode</th></tr></thead>
        <tbody>
        @forelse($data['rows'] as $i => $r)
            <tr>
                <td>{{ $i + 1 }}</td><td>{{ $r['anggota']?->nomor_anggota }} — {{ $r['anggota']?->name }}</td>
                <td>{{ $r['baru'] ? 'Ya' : '-' }}</td><td class="text-end">{{ $rp($r['pokok']) }}</td>
                <td class="text-end">{{ $rp($r['sisa_bulan_ini']) }}</td><td class="text-end">{{ $rp($r['sisa_bulan_lalu']) }}</td>
                <td class="text-end">{{ $rp($r['simpanan_pokok']) }}</td><td class="text-end">{{ $rp($r['simpanan_wajib']) }}</td>
                <td class="text-end">{{ $rp($r['bunga']) }}</td><td class="text-end">{{ $rp($r['angsuran']) }}</td>
                <td class="text-end fw-bold">{{ $rp($r['jumlah']) }}</td><td>{{ $r['angsuran_ke'] }}</td><td>{{ $r['lama'] }}</td><td>{{ $r['sisa_tenor'] }}</td><td>{{ $r['metode'] }}</td>
            </tr>
        @empty<tr><td colspan="15" class="text-center text-muted">Tidak ada tagihan bulan ini.</td></tr>@endforelse
        </tbody>
    </table></div>
    <h6 class="mt-3">Panel Potongan Gaji</h6>
    <div class="table-responsive"><table class="table table-sm table-bordered laporan-table">
        <thead><tr><th>Anggota</th><th class="text-end">Tagihan Toko</th><th class="text-end">Simpan Pinjam</th><th class="text-end">Total</th></tr></thead>
        <tbody>@foreach($data['rows'] as $r)<tr><td>{{ $r['anggota']?->name }}</td><td class="text-end">{{ $rp($r['tagihan_toko']) }}</td><td class="text-end">{{ $rp($r['jumlah']) }}</td><td class="text-end">{{ $rp($r['total_potongan']) }}</td></tr>@endforeach</tbody>
    </table></div>
    <div class="row mt-4"><div class="col-6 text-center">Ketua<br><br><br>____________________</div><div class="col-6 text-center">Bendahara<br><br><br>____________________</div></div>
</div></div>
