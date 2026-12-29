@php($rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.'))
<div class="card"><div class="card-body">
    <h5 class="mb-1">Detail Pembelian per Batch (Harga Kulak / Beli Grosir)</h5>
    <p class="text-muted mb-3">Periode: {{ $data['bulan']->translatedFormat('F Y') }}</p>
    <div class="table-responsive">
        <table class="table table-sm table-bordered laporan-table">
            <thead>
                <tr>
                    <th>Tanggal Terima</th>
                    <th>Produk</th>
                    <th>Kategori</th>
                    <th>Batch</th>
                    <th>Supplier</th>
                    <th>Kedaluwarsa</th>
                    <th class="text-end">Qty Beli</th>
                    <th class="text-end">Sisa Qty</th>
                    <th class="text-end">Harga Kulak</th>
                    <th class="text-end">Total Pembelian</th>
                    <th>Catatan</th>
                </tr>
            </thead>
            <tbody>
                @forelse($data['rows'] as $r)
                    <tr>
                        <td>{{ $r['tanggal']?->format('d-m-Y') }}</td>
                        <td>{{ $r['produk'] }}</td>
                        <td>{{ $r['kategori'] }}</td>
                        <td>#{{ $r['batch_id'] }}</td>
                        <td>{{ $r['supplier'] }}</td>
                        <td>{{ $r['kedaluwarsa']?->format('d-m-Y') ?? '-' }}</td>
                        <td class="text-end">{{ $r['qty_beli'] }}</td>
                        <td class="text-end">{{ $r['qty_sisa'] }}</td>
                        <td class="text-end">{{ $rp($r['harga_kulak']) }}</td>
                        <td class="text-end">{{ $rp($r['total']) }}</td>
                        <td>{{ $r['catatan'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="11" class="text-center text-muted">Tidak ada pembelian batch pada periode ini.</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <th colspan="6">Total</th>
                    <th class="text-end">{{ $data['total_qty'] }}</th>
                    <th colspan="2"></th>
                    <th class="text-end">{{ $rp($data['total_nilai']) }}</th>
                    <th></th>
                </tr>
            </tfoot>
        </table>
    </div>
</div></div>
