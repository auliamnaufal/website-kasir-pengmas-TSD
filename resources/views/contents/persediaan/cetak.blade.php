<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Rekap Persediaan {{ $dari->format('Y-m-d') }} - {{ $sampai->format('Y-m-d') }}</title>
    <style>
        body { font-family: Arial, Helvetica, sans-serif; margin: 24px; color: #111; font-size: 12px; }
        h1 { font-size: 17px; }
        h2 { font-size: 14px; margin-top: 18px; }
        table { border-collapse: collapse; width: 100%; margin-top: 8px; }
        th, td { border: 1px solid #444; padding: 3px 5px; }
        th { background: #eee; text-align: left; }
        .num { text-align: right; }
        .print-bar { margin-bottom: 12px; }
        @media print { .print-bar { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
    <div class="print-bar"><button onclick="window.print()">Cetak</button></div>
    <h1>Rekap Persediaan</h1>
    <div>Periode: {{ $dari->format('d-m-Y') }} s/d {{ $sampai->format('d-m-Y') }}</div>

    <h2>Ringkasan</h2>
    <table>
        <tr><th>Nilai stok awal</th><td class="num">Rp {{ number_format($data['opening_value'], 0, ',', '.') }}</td></tr>
        <tr><th>Masuk</th><td class="num">Rp {{ number_format($data['masuk'], 0, ',', '.') }}</td></tr>
        <tr><th>Keluar</th><td class="num">Rp {{ number_format($data['keluar'], 0, ',', '.') }}</td></tr>
        <tr><th>Retur anggota</th><td class="num">Rp {{ number_format($data['retur_value'], 0, ',', '.') }}</td></tr>
        <tr><th>Retur supplier</th><td class="num">Rp {{ number_format($data['supplier_value'], 0, ',', '.') }}</td></tr>
        <tr><th>Penyesuaian opname</th><td class="num">Rp {{ number_format($data['opname_value'], 0, ',', '.') }}</td></tr>
        <tr><th>Penghapusan</th><td class="num">Rp {{ number_format($data['penghapusan'], 0, ',', '.') }}</td></tr>
        <tr><th>Kerugian</th><td class="num">Rp {{ number_format($data['kerugian'], 0, ',', '.') }}</td></tr>
        <tr><th>Nilai stok akhir</th><td class="num">Rp {{ number_format($data['akhir_value'], 0, ',', '.') }}</td></tr>
    </table>

    <h2>Per Produk</h2>
    <table>
        <thead>
            <tr>
                <th>Produk</th>
                <th class="num">Stok awal</th>
                <th class="num">Masuk</th>
                <th class="num">Keluar</th>
                <th class="num">Retur</th>
                <th class="num">Retur supplier</th>
                <th class="num">Opname</th>
                <th class="num">Penghapusan</th>
                <th class="num">Stok fisik</th>
                <th class="num">Stok layak jual</th>
                <th class="num">Nilai akhir</th>
            </tr>
        </thead>
        <tbody>
            @forelse($data['per_product'] as $line)
                <tr>
                    <td>{{ $line['product']->product_name }}</td>
                    <td class="num">{{ $line['opening_qty'] }}</td>
                    <td class="num">{{ $line['masuk_qty'] }}</td>
                    <td class="num">{{ $line['keluar_qty'] }}</td>
                    <td class="num">{{ $line['retur_qty'] }}</td>
                    <td class="num">{{ $line['supplier_qty'] }}</td>
                    <td class="num">{{ $line['opname_qty'] }}</td>
                    <td class="num">{{ $line['hapus_qty'] }}</td>
                    <td class="num">{{ $line['fisik_qty'] }}</td>
                    <td class="num">{{ $line['akhir_qty'] }}</td>
                    <td class="num">Rp {{ number_format($line['akhir_value'], 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr><td colspan="11">Tidak ada pergerakan stok.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Kedaluwarsa (per {{ $sampai->format('d-m-Y') }})</h2>
    <table>
        <thead><tr><th>Produk</th><th>Batch</th><th>Kedaluwarsa</th><th class="num">Sisa</th><th class="num">Nilai</th><th class="num">Hari tersisa</th><th>Status</th></tr></thead>
        <tbody>
            @forelse($data['kedaluwarsa'] as $row)
                <tr>
                    <td>{{ $row['product']?->product_name }}</td>
                    <td>#{{ $row['batch']->id }}</td>
                    <td>{{ $row['batch']->expiry_date?->format('d-m-Y') }}</td>
                    <td class="num">{{ $row['remaining'] }}</td>
                    <td class="num">Rp {{ number_format($row['value'], 0, ',', '.') }}</td>
                    <td class="num">{{ $row['days_left'] }}</td>
                    <td>{{ $row['expired'] ? 'Kedaluwarsa' : 'Mendekati' }}</td>
                </tr>
            @empty
                <tr><td colspan="7">Tidak ada batch mendekati kedaluwarsa.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
