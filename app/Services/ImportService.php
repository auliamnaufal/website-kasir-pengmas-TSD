<?php

namespace App\Services;

use App\Models\Bagian;
use App\Models\Category;
use App\Models\ImportBatch;
use App\Models\Product;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class ImportService
{
    public const EMPLOYEE_HEADERS = [
        'nomor_anggota', 'nama', 'peran', 'bagian', 'jabatan', 'phone', 'email', 'nik', 'is_active',
    ];

    public const PRODUCT_HEADERS = [
        'nama_produk', 'kategori', 'harga_beli', 'harga_jual', 'has_expiry', 'opening_qty', 'expiry_date', 'deskripsi',
    ];

    public function __construct(private StockService $stock) {}

    public function read(UploadedFile $file): array
    {
        $spreadsheet = IOFactory::load($file->getRealPath());
        $raw = $spreadsheet->getActiveSheet()->toArray(null, true, false, false);

        if (count($raw) < 1) {
            return [];
        }

        $headers = array_map([$this, 'normalizeHeader'], array_shift($raw));
        $rows = [];

        foreach ($raw as $index => $values) {
            if (collect($values)->every(fn ($value) => $value === null || trim((string) $value) === '')) {
                continue;
            }

            $row = ['__row' => $index + 2];

            foreach ($headers as $position => $header) {
                if ($header !== '') {
                    $row[$header] = $values[$position] ?? null;
                }
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Validate employee rows. Nothing is written here (dry-run safe).
     *
     * @return array{rows: array<int, array>, errors: array<int, array{row: int, messages: array<int, string>}>}
     */
    public function analyzeEmployees(array $rows): array
    {
        $errors = [];
        $normalized = [];
        $seen = [];
        $seenEmails = [];
        $seenNik = [];
        $bagian = Bagian::all()->keyBy(fn ($item) => mb_strtolower($item->nama));

        foreach ($rows as $row) {
            $messages = [];
            $nomor = trim((string) ($row['nomor_anggota'] ?? ''));
            $nama = trim((string) ($row['nama'] ?? ''));

            if ($nomor === '') {
                $messages[] = 'nomor_anggota wajib diisi.';
            } elseif (isset($seen[$nomor])) {
                $messages[] = 'nomor_anggota duplikat di dalam file.';
            }
            $seen[$nomor] = true;

            if ($nama === '') {
                $messages[] = 'nama wajib diisi.';
            }

            $peran = trim((string) ($row['peran'] ?? '')) ?: 'anggota';
            if (! in_array($peran, User::ROLES, true)) {
                $messages[] = 'peran harus salah satu: '.implode(', ', User::ROLES).'.';
            }

            $bagianNama = trim((string) ($row['bagian'] ?? ''));
            $bagianId = null;
            if ($bagianNama !== '') {
                $found = $bagian->get(mb_strtolower($bagianNama));
                if (! $found) {
                    $messages[] = 'bagian "'.$bagianNama.'" belum terdaftar.';
                } else {
                    $bagianId = $found->id;
                }
            }

            $email = trim((string) ($row['email'] ?? ''));
            if ($email !== '') {
                $emailKey = mb_strtolower($email);
                if (isset($seenEmails[$emailKey])) {
                    $messages[] = 'email duplikat di dalam file.';
                }
                $seenEmails[$emailKey] = true;

                $exists = User::where('email', $email)
                    ->when($nomor !== '', fn ($q) => $q->where('nomor_anggota', '!=', $nomor))
                    ->exists();
                if ($exists) {
                    $messages[] = 'email sudah dipakai akun lain.';
                }
            }

            $nik = trim((string) ($row['nik'] ?? ''));
            if ($nik !== '') {
                if (isset($seenNik[$nik])) {
                    $messages[] = 'nik duplikat di dalam file.';
                }
                $seenNik[$nik] = true;

                $nikExists = User::where('nik', $nik)
                    ->when($nomor !== '', fn ($q) => $q->where('nomor_anggota', '!=', $nomor))
                    ->exists();
                if ($nikExists) {
                    $messages[] = 'nik sudah dipakai akun lain.';
                }
            }

            $isActive = $this->parseBool($row['is_active'] ?? null, true);

            if ($messages) {
                $errors[] = ['row' => $row['__row'], 'messages' => $messages];
            }

            $normalized[] = [
                'row' => $row['__row'],
                'nomor_anggota' => $nomor,
                'name' => $nama,
                'role' => $peran,
                'bagian_id' => $bagianId,
                'jabatan' => trim((string) ($row['jabatan'] ?? '')) ?: null,
                'phone' => trim((string) ($row['phone'] ?? '')) ?: null,
                'email' => $email ?: null,
                'nik' => $nik ?: null,
                'is_active' => $isActive,
            ];
        }

        return ['rows' => $normalized, 'errors' => $errors];
    }

    /**
     * Upsert by nomor_anggota. Existing passwords are never changed.
     *
     * @return array{created: int, updated: int, passwords: array<int, array{nomor_anggota: string, nama: string, kata_sandi: string}>}
     */
    public function commitEmployees(array $rows, User $actor): array
    {
        return DB::transaction(function () use ($rows, $actor) {
            $created = 0;
            $updated = 0;
            $passwords = [];

            foreach ($rows as $row) {
                $existing = User::where('nomor_anggota', $row['nomor_anggota'])->first();

                if ($existing) {
                    $existing->update([
                        'name' => $row['name'],
                        'role' => $row['role'],
                        'bagian_id' => $row['bagian_id'],
                        'jabatan' => $row['jabatan'],
                        'phone' => $row['phone'],
                        'email' => $row['email'],
                        'nik' => $row['nik'],
                        'is_active' => $row['is_active'],
                    ]);
                    $updated++;
                } else {
                    $plain = Str::password(12);
                    User::create([
                        'nomor_anggota' => $row['nomor_anggota'],
                        'name' => $row['name'],
                        'role' => $row['role'],
                        'bagian_id' => $row['bagian_id'],
                        'jabatan' => $row['jabatan'],
                        'phone' => $row['phone'],
                        'email' => $row['email'],
                        'nik' => $row['nik'],
                        'is_active' => $row['is_active'],
                        'password' => Hash::make($plain),
                        'must_change_password' => true,
                        'created_by' => $actor->user_id,
                    ]);
                    $passwords[] = [
                        'nomor_anggota' => $row['nomor_anggota'],
                        'nama' => $row['name'],
                        'kata_sandi' => $plain,
                    ];
                    $created++;
                }
            }

            return compact('created', 'updated', 'passwords');
        });
    }

    /**
     * @return array{rows: array<int, array>, errors: array<int, array{row: int, messages: array<int, string>}>, catatan: array<int, string>}
     */
    public function analyzeProducts(array $rows): array
    {
        $errors = [];
        $normalized = [];
        $catatan = [];
        $seen = [];
        $categories = Category::all()->keyBy(fn ($item) => mb_strtolower($item->category_name));

        foreach ($rows as $row) {
            $messages = [];
            $nama = trim((string) ($row['nama_produk'] ?? ''));
            $kategori = trim((string) ($row['kategori'] ?? ''));
            $hargaBeli = $this->number($row['harga_beli'] ?? null);
            $hargaJual = $this->number($row['harga_jual'] ?? null);
            $openingQty = (int) ($row['opening_qty'] ?? 0);
            $hasExpiry = $this->parseBool($row['has_expiry'] ?? null, false);
            $expiry = $this->parseDate($row['expiry_date'] ?? null);

            if ($nama === '') {
                $messages[] = 'nama_produk wajib diisi.';
            } elseif (isset($seen[mb_strtolower($nama)])) {
                $messages[] = 'nama_produk duplikat di dalam file.';
            }
            $seen[mb_strtolower($nama)] = true;

            if ($kategori === '') {
                $messages[] = 'kategori wajib diisi.';
            } elseif (! $categories->has(mb_strtolower($kategori))) {
                $catatan[] = 'Kategori "'.$kategori.'" akan dibuat.';
            }

            if ($hargaBeli === null || $hargaBeli < 0) {
                $messages[] = 'harga_beli harus angka >= 0.';
            }

            if ($hargaJual === null || $hargaJual < 0) {
                $messages[] = 'harga_jual harus angka >= 0.';
            }

            if ($openingQty < 0) {
                $messages[] = 'opening_qty tidak boleh negatif.';
            }

            if ($expiry === false) {
                $messages[] = 'expiry_date tidak valid (gunakan YYYY-MM-DD).';
            }

            if ($messages) {
                $errors[] = ['row' => $row['__row'], 'messages' => $messages];
            }

            $normalized[] = [
                'row' => $row['__row'],
                'nama_produk' => $nama,
                'kategori' => $kategori,
                'harga_beli' => $hargaBeli ?? 0,
                'harga_jual' => $hargaJual ?? 0,
                'has_expiry' => $hasExpiry,
                'opening_qty' => $openingQty,
                'expiry_date' => $expiry instanceof Carbon ? $expiry->toDateString() : null,
                'deskripsi' => trim((string) ($row['deskripsi'] ?? '')) ?: null,
            ];
        }

        return ['rows' => $normalized, 'errors' => $errors, 'catatan' => array_values(array_unique($catatan))];
    }

    /**
     * Upsert by case-insensitive product name; opening_qty is always a new
     * receipt/batch, never an overwrite of existing stock.
     *
     * @return array{created: int, updated: int, batches: int}
     */
    public function commitProducts(array $rows, User $actor): array
    {
        return DB::transaction(function () use ($rows, $actor) {
            $created = 0;
            $updated = 0;
            $batches = 0;

            foreach ($rows as $row) {
                $category = Category::whereRaw('LOWER(category_name) = ?', [mb_strtolower($row['kategori'])])->first()
                    ?? Category::create(['category_name' => $row['kategori']]);

                $product = Product::whereRaw('LOWER(product_name) = ?', [mb_strtolower($row['nama_produk'])])->first();

                if ($product) {
                    $product->update([
                        'product_name' => $row['nama_produk'],
                        'category_id' => $category->category_id,
                        'harga_beli' => $row['harga_beli'],
                        'harga_jual' => $row['harga_jual'],
                        'has_expiry' => $row['has_expiry'],
                        'deskripsi' => $row['deskripsi'],
                    ]);
                    $updated++;
                } else {
                    $product = Product::create([
                        'product_name' => $row['nama_produk'],
                        'category_id' => $category->category_id,
                        'quantity_in_stock' => 0,
                        'harga_beli' => $row['harga_beli'],
                        'harga_jual' => $row['harga_jual'],
                        'has_expiry' => $row['has_expiry'],
                        'deskripsi' => $row['deskripsi'],
                        'created_by' => $actor->user_id,
                    ]);
                    $created++;
                }

                if ($row['opening_qty'] > 0) {
                    $this->stock->receive(
                        $product,
                        $row['opening_qty'],
                        $row['harga_beli'],
                        $row['has_expiry'] ? $row['expiry_date'] : null,
                        null,
                        null,
                        'Import produk',
                    );
                    $batches++;
                }
            }

            return compact('created', 'updated', 'batches');
        });
    }

    public function log(
        string $type,
        string $mode,
        UploadedFile $file,
        int $totalRows,
        array $errors,
        User $actor,
        ?array $notes = null,
    ): ImportBatch {
        return ImportBatch::create([
            'type' => $type,
            'mode' => $mode,
            'file_name' => $file->getClientOriginalName(),
            'hash' => hash_file('sha256', $file->getRealPath()),
            'total_rows' => $totalRows,
            'failed_rows' => count($errors),
            'errors' => $errors,
            'notes' => $notes,
            'created_by' => $actor->user_id,
        ]);
    }

    public function template(string $type): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $headers = $type === 'karyawan' ? self::EMPLOYEE_HEADERS : self::PRODUCT_HEADERS;
        $sheet->fromArray($headers, null, 'A1');
        $sheet->getStyle('A1:I1')->getFont()->setBold(true);
        foreach (range('A', 'I') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        if ($type === 'karyawan') {
            $bagianSheet = $spreadsheet->createSheet();
            $bagianSheet->setTitle('Daftar Bagian');
            $bagianSheet->fromArray(['nama_bagian'], null, 'A1');
            $bagianSheet->getStyle('A1')->getFont()->setBold(true);
            $row = 2;
            foreach (Bagian::orderBy('nama')->get() as $item) {
                $bagianSheet->setCellValueExplicit('A'.$row, $item->nama.' ('.($item->is_active ? 'aktif' : 'nonaktif').')', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $row++;
            }
        }

        return $spreadsheet;
    }

    private function normalizeHeader($header): string
    {
        $header = strtolower(trim((string) $header));
        $header = preg_replace('/^\xEF\xBB\xBF/', '', $header);

        return trim(preg_replace('/[^a-z0-9]+/', '_', $header), '_');
    }

    private function parseBool($value, bool $default): bool
    {
        if ($value === null || trim((string) $value) === '') {
            return $default;
        }

        return in_array(mb_strtolower(trim((string) $value)), ['1', 'ya', 'true', 'y', 'aktif'], true);
    }

    private function number($value): ?float
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $value = str_replace(' ', '', (string) $value);

        if (str_contains($value, ',') && str_contains($value, '.')) {
            // Indonesian: 10.000,50
            $normalized = str_replace(['.', ','], ['', '.'], $value);
        } elseif (preg_match('/^\d{1,3}(,\d{3})+$/', $value)) {
            // 1,500 is a thousands separator, not a decimal comma.
            $normalized = str_replace(',', '', $value);
        } elseif (str_contains($value, ',')) {
            $normalized = str_replace(',', '.', $value);
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $value)) {
            // 10.000 and 1.000.000 are thousands separators.
            $normalized = str_replace('.', '', $value);
        } else {
            $normalized = $value;
        }

        return is_numeric($normalized) ? (float) $normalized : null;
    }

    private function strictDate(string $value, string $format): Carbon|false
    {
        $date = Carbon::createFromFormat('!'.$format, $value);

        return $date && $date->format($format) === $value ? $date : false;
    }

    /** @return Carbon|false|null false means invalid, null means empty */
    private function parseDate($value): Carbon|false|null
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        try {
            if (is_numeric($value)) {
                if (strlen((string) $value) === 8) {
                    return $this->strictDate((string) $value, 'Ymd');
                }

                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value));
            }

            return $this->strictDate((string) $value, 'Y-m-d');
        } catch (\Throwable) {
            return false;
        }
    }
}
