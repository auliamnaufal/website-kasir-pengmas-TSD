<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Tagihan Perorangan {{ $bulan->format('Y-m') }}</title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 11px; margin: 16px; color: #111; }
        .page { page-break-after: always; }
        .page:last-child { page-break-after: auto; }
        h2 { text-align: center; margin: 0 0 4px; }
        p.meta { text-align: center; margin: 0 0 10px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #444; padding: 3px 5px; }
        th { background: #eee; }
        .num { text-align: right; }
        @media print { .print-bar { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
<div class="print-bar"><button onclick="window.print()">Cetak Semua</button></div>
@forelse($rows as $data)
    <div class="page">
        <h2>TAGIHAN KARYAWAN</h2>
        <p class="meta">{{ $data['bulan']->translatedFormat('F Y') }} — {{ $data['user']->nomor_anggota }} {{ $data['user']->name }}</p>
        <table>
            <thead><tr><th>Tanggal</th><th>Nama Barang</th><th>Jenis</th><th class="num">Jumlah</th><th class="num">Pembayaran</th><th class="num">Sisa</th></tr></thead>
            <tbody>
                <tr><td></td><td colspan="4">Sisa Bulan Kemarin</td><td class="num">{{ number_format($data['opening'], 0, ',', '.') }}</td></tr>
                @foreach($data['rows'] as $r)
                    <tr><td>{{ $r['tanggal']?->format('d-m-Y') }}</td><td>{{ $r['barang'] }}</td><td>{{ $r['jenis'] }}</td><td class="num">{{ $r['jumlah'] ? number_format($r['jumlah'], 0, ',', '.') : '-' }}</td><td class="num">{{ $r['pembayaran'] ? number_format($r['pembayaran'], 0, ',', '.') : '-' }}</td><td class="num">{{ number_format($r['sisa'], 0, ',', '.') }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
@empty
    <p>Tidak ada tagihan pada periode ini.</p>
@endforelse
</body>
</html>
