<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Tagihan {{ $ownerLabel }} {{ $period }}</title>
    <style>
        body { font-family: Arial, Helvetica, sans-serif; color: #111; margin: 24px; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        h2 { font-size: 15px; margin: 18px 0 8px; }
        .meta { margin-bottom: 16px; font-size: 13px; }
        .meta table { border-collapse: collapse; }
        .meta td { padding: 2px 12px 2px 0; }
        table.items { width: 100%; border-collapse: collapse; font-size: 12px; }
        table.items th, table.items td { border: 1px solid #444; padding: 4px 6px; }
        table.items th { background: #eee; text-align: left; }
        .num { text-align: right; }
        .total { margin-top: 10px; font-weight: bold; text-align: right; }
        .signatures { margin-top: 40px; display: flex; justify-content: space-between; gap: 24px; font-size: 12px; }
        .signature { flex: 1; text-align: center; }
        .signature .line { margin-top: 56px; border-top: 1px solid #111; padding-top: 4px; }
        .print-bar { margin-bottom: 16px; }
        .text-center { text-align: center; }
        .text-end { text-align: right; }
        .text-muted { color: #666; }
        .fw-bold { font-weight: bold; }
        .mb-1 { margin: 0 0 4px; }
        .mt-2 { margin-top: 8px; }
        .mt-4 { margin-top: 20px; }
        h5 { font-size: 16px; margin: 0 0 12px; }
        h6 { font-size: 13px; margin: 14px 0 6px; }
        table.laporan-table { width: 100%; border-collapse: collapse; font-size: 12px; }
        table.laporan-table th, table.laporan-table td { border: 1px solid #444; padding: 4px 6px; }
        table.laporan-table th { background: #eee; }
        .row { display: flex; justify-content: space-between; gap: 24px; font-size: 12px; }
        .col-6 { flex: 1; }
        @media print { .print-bar { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
    <div class="print-bar">
        <button onclick="window.print()">Cetak</button>
    </div>

    @if($ownerType === 'bagian' && $kantorReport)
        @include('contents.laporan.partials.tagihan-kantor', ['data' => $kantorReport])
    @else
        <h1>TAGIHAN PERORANGAN</h1>
        <div class="meta">
            <table>
                <tr>
                    <td>Pemilik tagihan</td>
                    <td>: {{ $ownerLabel }}</td>
                </tr>
                @if($ownerNumber)
                <tr><td>NDP</td><td>: {{ $ownerNumber }}</td></tr>
                @endif
                <tr><td>Periode</td><td>: {{ $period }} (cut-off 16–15)</td></tr>
                <tr><td>Dicetak</td><td>: {{ now()->format('d-m-Y H:i') }}</td></tr>
            </table>
        </div>

        <table class="items">
            <thead>
                <tr>
                    <th>No</th>
                    <th>Tanggal</th>
                    <th>Peminta</th>
                    <th>Barang</th>
                    <th class="num">Qty</th>
                    <th class="num">Harga</th>
                    <th class="num">Total</th>
                    <th>Kasir</th>
                </tr>
            </thead>
            <tbody>
                @php($no = 1)
                @forelse($rows as $row)
                    @if($row['items']->isNotEmpty())
                        @foreach($row['items'] as $item)
                            <tr>
                                <td>{{ $no++ }}</td>
                                <td>{{ $row['piutang']->created_at?->format('d-m-Y') }}</td>
                                <td>{{ $row['peminta'] ?? '-' }}</td>
                                <td>{{ $item->product?->product_name ?? $item->product_id }}</td>
                                <td class="num">{{ $item->quantity }}</td>
                                <td class="num">Rp {{ number_format((float) $item->unit_price, 0, ',', '.') }}</td>
                                <td class="num">Rp {{ number_format((float) $item->unit_price * $item->quantity, 0, ',', '.') }}</td>
                                <td>{{ $row['kasir'] ?? '-' }}</td>
                            </tr>
                        @endforeach
                    @else
                        <tr>
                            <td>{{ $no++ }}</td>
                            <td>{{ $row['piutang']->created_at?->format('d-m-Y') }}</td>
                            <td>{{ $row['peminta'] ?? '-' }}</td>
                            <td>{{ $row['piutang']->keterangan ?? $row['piutang']->sourceLabel() }}</td>
                            <td class="num">1</td>
                            <td class="num">-</td>
                            <td class="num">Rp {{ number_format((float) $row['piutang']->amount, 0, ',', '.') }}</td>
                            <td>{{ $row['kasir'] ?? '-' }}</td>
                        </tr>
                    @endif
                @empty
                    <tr><td colspan="8">Tidak ada baris tagihan.</td></tr>
                @endforelse
            </tbody>
        </table>

        <div class="total">Total: Rp {{ number_format($total, 0, ',', '.') }}</div>

        <div class="signatures">
            @foreach($pemintaList as $peminta)
                <div class="signature">
                    <div>Peminta</div>
                    <div class="line">{{ $peminta }}</div>
                </div>
            @endforeach
            <div class="signature">
                <div>Mengetahui Kabag</div>
                <div class="line">(...................................)</div>
            </div>
        </div>
    @endif
</body>
</html>
