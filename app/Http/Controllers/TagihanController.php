<?php

namespace App\Http\Controllers;

use App\Models\Bagian;
use App\Models\Payment;
use App\Models\Piutang;
use App\Models\User;
use App\Services\TagihanService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class TagihanController extends Controller
{
    public function __construct(private TagihanService $tagihan) {}

    public function index(Request $request)
    {
        $filters = $request->validate([
            'period' => ['nullable', 'string', 'regex:/^\d{4}-\d{2}$/'],
            'owner_type' => ['nullable', Rule::in(['anggota', 'bagian'])],
            'owner_id' => ['nullable', 'integer', 'required_with:owner_type'],
            'status' => ['nullable', Rule::in(['lunas', 'belum_lunas'])],
        ]);

        $groups = $this->tagihan->grouped(
            $filters['period'] ?? null,
            $filters['owner_type'] ?? null,
            isset($filters['owner_id']) ? (int) $filters['owner_id'] : null,
            $filters['status'] ?? null,
        );

        return view('contents.tagihan.index', [
            'groups' => $groups,
            'filters' => $filters,
            'anggotaOptions' => User::aktif()->orderBy('name')->get(),
            'bagianOptions' => Bagian::orderBy('nama')->get(),
            'periodeSekarang' => Piutang::periodFor(now()),
        ]);
    }

    public function export(Request $request)
    {
        $filters = $request->validate([
            'period' => ['nullable', 'string', 'regex:/^\d{4}-\d{2}$/'],
            'owner_type' => ['nullable', Rule::in(['anggota', 'bagian'])],
            'owner_id' => ['nullable', 'integer', 'required_with:owner_type'],
            'status' => ['nullable', Rule::in(['lunas', 'belum_lunas'])],
        ]);

        $groups = $this->tagihan->grouped(
            $filters['period'] ?? null,
            $filters['owner_type'] ?? null,
            isset($filters['owner_id']) ? (int) $filters['owner_id'] : null,
            $filters['status'] ?? null,
        );

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Tagihan');

        $sheet->fromArray([
            'Pemilik',
            'Jenis',
            'Nomor anggota/bagian',
            'Periode',
            'Jumlah baris',
            'Total',
            'Status',
            'Tanggal pelunasan',
        ], null, 'A1');

        $row = 2;
        foreach ($groups as $group) {
            $sheet->fromArray([
                $group['owner_name'],
                $group['owner_type'] === 'anggota' ? 'Anggota' : 'Bagian',
                $group['owner_number'] ?? '-',
                $group['period'],
                $group['count'],
                $group['total'],
                $group['status'] === 'lunas' ? 'Lunas' : 'Belum lunas',
                $group['settled_at'] ? Carbon::parse($group['settled_at'])->format('Y-m-d H:i') : '-',
            ], null, 'A'.$row);

            // Owner/number/status are user-controlled strings: store them as
            // text so Excel cannot evaluate them as formulas.
            foreach (['A', 'B', 'C', 'D', 'G', 'H'] as $column) {
                $cell = $sheet->getCell($column.$row);
                $cell->setValueExplicit((string) $cell->getValue(), DataType::TYPE_STRING);
            }

            $row++;
        }

        $sheet->getStyle('A1:H1')->getFont()->setBold(true);
        $sheet->getStyle('F2:F'.$row)->getNumberFormat()->setFormatCode('#,##0');
        foreach (range('A', 'H') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        $writer = new Xlsx($spreadsheet);
        $filename = 'tagihan-'.now()->format('Ymd-His').'.xlsx';

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function detail(Request $request)
    {
        $data = $request->validate([
            'owner_type' => ['required', Rule::in(['anggota', 'bagian'])],
            'owner_id' => ['required', 'integer'],
            'period' => ['required', 'string', 'regex:/^\d{4}-\d{2}$/'],
        ]);

        $rows = $this->tagihan->ownerQuery($data['owner_type'], (int) $data['owner_id'])
            ->tagihan()
            ->with(['user', 'bagian', 'settledBy'])
            ->where('period', $data['period'])
            ->orderBy('id')
            ->get();

        $payments = Payment::with(['order.creator', 'order.orderDetails.product'])
            ->whereIn('payment_id', $rows->where('source_type', 'pembelian')->pluck('source_id'))
            ->get()
            ->keyBy('payment_id');

        $detailRows = $rows->map(function (Piutang $row) use ($payments) {
            $payment = $row->source_type === 'pembelian' ? $payments->get($row->source_id) : null;

            return [
                'piutang' => $row,
                'order' => $payment?->order,
                'items' => $payment?->order?->orderDetails ?? collect(),
            ];
        });

        $ownerLabel = $data['owner_type'] === 'anggota'
            ? User::find($data['owner_id'])?->name
            : Bagian::find($data['owner_id'])?->nama;

        return view('contents.tagihan.detail', [
            'rows' => $detailRows,
            'ownerType' => $data['owner_type'],
            'ownerId' => (int) $data['owner_id'],
            'ownerLabel' => $ownerLabel,
            'period' => $data['period'],
            'total' => round((float) $rows->sum('amount'), 2),
            'status' => $rows->isNotEmpty() && $rows->every(fn ($row) => $row->status === 'lunas') ? 'lunas' : 'belum_lunas',
        ]);
    }

    public function pelunasan(Request $request)
    {
        $data = $request->validate([
            'owner_type' => ['required', Rule::in(['anggota', 'bagian'])],
            'owner_id' => ['required', 'integer'],
            'period' => ['required', 'string', 'regex:/^\d{4}-\d{2}$/'],
            'method' => ['required', Rule::in(['tunai', 'transfer'])],
            'paid_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $this->tagihan->lunasi(
            $request->user(),
            $data['owner_type'],
            (int) $data['owner_id'],
            $data['period'],
            $data['method'],
            $data['note'] ?? null,
            isset($data['paid_at']) ? Carbon::parse($data['paid_at']) : null,
        );

        return redirect()
            ->route('tagihan.detail', [
                'owner_type' => $data['owner_type'],
                'owner_id' => $data['owner_id'],
                'period' => $data['period'],
            ])
            ->with('success', 'Pelunasan tagihan berhasil dicatat.');
    }

    public function penyesuaian(Request $request)
    {
        $data = $request->validate([
            'owner_type' => ['required', Rule::in(['anggota', 'bagian'])],
            'owner_id' => ['required', 'integer'],
            'period' => ['required', 'string', 'regex:/^\d{4}-\d{2}$/'],
            'amount' => ['required', 'numeric', 'not_in:0'],
            'keterangan' => ['required', 'string', 'max:255'],
        ]);

        $this->tagihan->penyesuaian(
            $request->user(),
            $data['owner_type'],
            (int) $data['owner_id'],
            $data['period'],
            (float) $data['amount'],
            $data['keterangan'],
        );

        return redirect()
            ->route('tagihan.detail', [
                'owner_type' => $data['owner_type'],
                'owner_id' => $data['owner_id'],
                'period' => $data['period'],
            ])
            ->with('success', 'Penyesuaian tagihan dicatat.');
    }
}
