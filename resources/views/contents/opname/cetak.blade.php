<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Opname {{ $opname->period }}</title>
    <style>
        body { font-family: Arial, Helvetica, sans-serif; margin: 24px; color: #111; font-size: 12px; }
        h1 { font-size: 17px; }
        table { border-collapse: collapse; width: 100%; margin-top: 10px; }
        th, td { border: 1px solid #444; padding: 3px 5px; }
        th { background: #eee; text-align: left; }
        .num { text-align: right; }
        .print-bar { margin-bottom: 12px; }
        .signatures { margin-top: 40px; display: flex; justify-content: space-between; gap: 30px; }
        .signature { flex: 1; text-align: center; }
        .signature .line { margin-top: 56px; border-top: 1px solid #111; padding-top: 4px; }
        @media print { .print-bar { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
    <div class="print-bar"><button onclick="window.print()">Cetak</button></div>
    <h1>Hasil Opname — {{ $opname->period }}</h1>
    <div>Status: {{ $opname->status === 'approved' ? 'Disetujui' : 'Draft' }}</div>
    <div>Dibuat oleh: {{ $opname->creator?->name ?? '-' }}</div>
    @if($opname->approved_at)
        <div>Disetujui: {{ $opname->approved_at->format('d-m-Y H:i') }} oleh {{ $opname->approvedBy?->name ?? '-' }}</div>
    @endif

    <table>
        <thead>
            <tr>
                <th>Produk</th>
                <th>Batch</th>
                <th class="num">Stok sistem</th>
                <th class="num">Hasil hitung</th>
                <th class="num">Selisih</th>
            </tr>
        </thead>
        <tbody>
            @foreach($opname->lines as $line)
                <tr>
                    <td>{{ $line->product?->product_name }}</td>
                    <td>{{ $line->batch_id ? '#'.$line->batch_id : '-' }}</td>
                    <td class="num">{{ $line->system_qty }}</td>
                    <td class="num">{{ $line->counted_qty ?? '-' }}</td>
                    <td class="num">{{ $line->difference }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="signatures">
        <div class="signature"><div>Petugas Opname</div><div class="line">(...................................)</div></div>
        <div class="signature"><div>Mengetahui Kabag</div><div class="line">(...................................)</div></div>
    </div>
</body>
</html>
