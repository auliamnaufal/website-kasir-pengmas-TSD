<?php

namespace App\Http\Controllers;

use App\Models\ImportBatch;
use App\Services\AuditLogger;
use App\Services\ImportService;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ImportController extends Controller
{
    public function __construct(private ImportService $imports, private AuditLogger $audit) {}

    public function index()
    {
        return view('contents.import', [
            'batches' => ImportBatch::with('creator')->orderByDesc('id')->limit(20)->get(),
        ]);
    }

    public function template(string $type)
    {
        abort_unless(in_array($type, ['anggota', 'produk'], true), 404);

        $employee = $type !== 'produk';
        $writer = new Xlsx($this->imports->template($employee ? 'anggota' : 'produk'));

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, 'template-import-'.($employee ? 'anggota' : 'produk').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function employees(Request $request)
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:2048'],
            'mode' => ['required', 'in:periksa,simpan'],
        ]);

        $file = $request->file('file');
        $rows = $this->imports->read($file);
        $analysis = $this->imports->analyzeEmployees($rows);
        $errors = $analysis['errors'];

        if ($data['mode'] === 'simpan' && $errors === []) {
            $result = $this->imports->commitEmployees($analysis['rows'], $request->user());
            $this->record('anggota', 'simpan', $file, count($analysis['rows']), 0, $request->user());

            session()->put('import_passwords', $result['passwords']);

            return redirect()->route('import.index')->with('success', sprintf(
                'Import Anggota selesai: %d baru, %d diperbarui.',
                $result['created'],
                $result['updated'],
            ));
        }

        $logMode = $data['mode'] === 'simpan' ? 'gagal' : 'periksa';
        $batch = $this->record('anggota', $logMode, $file, count($analysis['rows']), count($errors), $request->user(), $errors);

        return redirect()->route('import.index')
            ->with('import_batch_id', $batch->id)
            ->with('import_errors', $errors)
            ->with('import_preview', array_slice($analysis['rows'], 0, 50))
            ->with('import_message', $errors === []
                ? 'Pemeriksaan selesai tanpa kesalahan. Klik Simpan untuk menulis.'
                : 'Import dibatalkan; perbaiki baris yang gagal lalu unggah ulang.');
    }

    public function products(Request $request)
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:2048'],
            'mode' => ['required', 'in:periksa,simpan'],
        ]);

        $file = $request->file('file');
        $rows = $this->imports->read($file);
        $analysis = $this->imports->analyzeProducts($rows);
        $errors = $analysis['errors'];

        if ($data['mode'] === 'simpan' && $errors === []) {
            $result = $this->imports->commitProducts($analysis['rows'], $request->user());
            $this->record('produk', 'simpan', $file, count($analysis['rows']), 0, $request->user(), [], $analysis['catatan']);

            $message = sprintf(
                'Import produk selesai: %d baru, %d diperbarui, %d batch awal.',
                $result['created'],
                $result['updated'],
                $result['batches'],
            );
            if ($analysis['catatan'] !== []) {
                $message .= ' '.implode(' ', $analysis['catatan']);
            }

            return redirect()->route('import.index')->with('success', $message);
        }

        $logMode = $data['mode'] === 'simpan' ? 'gagal' : 'periksa';
        $batch = $this->record('produk', $logMode, $file, count($analysis['rows']), count($errors), $request->user(), $errors, $analysis['catatan']);

        return redirect()->route('import.index')
            ->with('import_batch_id', $batch->id)
            ->with('import_errors', $errors)
            ->with('import_preview', array_slice($analysis['rows'], 0, 50))
            ->with('import_catatan', $analysis['catatan'])
            ->with('import_message', $errors === []
                ? 'Pemeriksaan selesai tanpa kesalahan. Klik Simpan untuk menulis.'
                : 'Import dibatalkan; perbaiki baris yang gagal lalu unggah ulang.');
    }

    private function record(
        string $type,
        string $mode,
        $file,
        int $totalRows,
        int $failedRows,
        $actor,
        array $errors = [],
        array $notes = [],
    ): ImportBatch {
        $batch = $this->imports->log($type, $mode, $file, $totalRows, $errors, $actor, $notes ?: null);

        $this->audit->record('import.dijalankan', 'import_batches', $batch->id, null, [
            'type' => $type,
            'mode' => $mode,
            'file_name' => $batch->file_name,
            'hash' => $batch->hash,
            'total_rows' => $totalRows,
            'failed_rows' => $failedRows,
        ]);

        return $batch;
    }

    public function errors(ImportBatch $batch)
    {
        $errors = $batch->errors ?? [];

        return response()->streamDownload(function () use ($errors) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['baris', 'kesalahan']);
            foreach ($errors as $error) {
                fputcsv($out, [$error['row'] ?? '', $this->csvSafe(implode(' | ', $error['messages'] ?? [$error]))]);
            }
            fclose($out);
        }, 'kesalahan-import-'.$batch->id.'.csv', ['Content-Type' => 'text/csv']);
    }

    private function csvSafe(string $value): string
    {
        // Prevent spreadsheet formula injection in downloaded CSV.
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    public function passwords(Request $request)
    {
        $passwords = $request->session()->pull('import_passwords', []);

        return response()->streamDownload(function () use ($passwords) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['nomor_anggota', 'nama', 'kata_sandi']);
            foreach ($passwords as $password) {
                fputcsv($out, array_map(fn ($value) => $this->csvSafe((string) $value), $password));
            }
            fclose($out);
        }, 'kata-sandi-sementara.csv', ['Content-Type' => 'text/csv']);
    }
}
