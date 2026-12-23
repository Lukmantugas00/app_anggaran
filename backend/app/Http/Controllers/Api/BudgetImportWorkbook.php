<?php

namespace App\Http\Controllers\Api;

use App\Models\BudgetEntry;
use App\Models\BudgetEntryDetail;
use App\Models\ImportHistory;
use App\Models\Indikator;
use App\Models\Kegiatan;
use App\Models\Opd;
use App\Models\PrioritasKabupaten;
use App\Models\PrioritasNasional;
use App\Models\PrioritasProvinsi;
use App\Models\Program;
use App\Models\Subkegiatan;
use App\Models\TahunAnggaran;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;
use ZipArchive;

/**
 * Template, pembacaan, dan validasi berkas Excel import anggaran (FASE 5).
 *
 * Format (disetujui 2026-11-30): satu sheet "Data_Anggaran", satu baris = satu rincian.
 * Baris dengan No_Usulan sama membentuk satu usulan; kolom tingkat usulan cukup diisi
 * pada baris pertama usulan (bila diisi di baris lain harus sama).
 * Kebijakan: semua-atau-tidak: import hanya dapat dikonfirmasi bila seluruh baris valid.
 * Duplikat: usulan Tahun + SKPD + Subkegiatan yang sudah ada di database atau di berkas.
 */
class BudgetImportWorkbook
{
    use ManagesBudgetEntries;

    public const SHEET = 'Data_Anggaran';

    public const MAX_FILE_KB = 5120;

    public const MAX_ROWS = 2000;

    public const MAX_USULAN = 500;

    public const MAX_RINCIAN_PER_USULAN = 200;

    /** Guard against zip bombs: total uncompressed size of the .xlsx package. */
    public const MAX_UNCOMPRESSED_BYTES = 50 * 1024 * 1024;

    public const ALLOWED_MIME = [
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/zip',
        'application/x-zip-compressed',
    ];

    /**
     * Column → [level, required, type, help]. Order is the template order.
     * level: usulan (per No_Usulan) | rincian (per row). type: text|code|year|rupiah|volume.
     *
     * @var array<string, array{0: string, 1: bool, 2: string, 3: string}>
     */
    /**
     * Header names of templates made before the OPD → SKPD rename, still accepted on import.
     *
     * @var array<string, string>
     */
    public const LEGACY_HEADERS = [
        'Kode_OPD' => 'Kode_SKPD',
        'Pelaksana_OPD' => 'Pelaksana_SKPD',
    ];

    public const COLUMNS = [
        'No_Usulan' => ['usulan', true, 'code', 'Nomor pengelompokan di berkas ini (mis. 1, 2, 3). Baris dengan nomor sama = satu usulan.'],
        'Tahun' => ['usulan', true, 'year', 'Tahun anggaran aktif, 4 digit (mis. 2026).'],
        'Kode_SKPD' => ['usulan', true, 'code', 'Kode atau singkatan SKPD (lihat Referensi_Master). Operator hanya SKPD sendiri.'],
        'Kode_PN' => ['usulan', true, 'code', 'Kode Prioritas Nasional.'],
        'Kode_PP' => ['usulan', true, 'code', 'Kode Prioritas Provinsi; harus anak dari Kode_PN.'],
        'Kode_PK' => ['usulan', true, 'code', 'Kode Prioritas Kabupaten; harus anak dari Kode_PP.'],
        'Kode_Program' => ['usulan', true, 'code', 'Kode Program kewenangan SKPD.'],
        'Kode_Indikator_Program' => ['usulan', false, 'code', 'Kosongkan bila Program hanya punya satu indikator (terisi otomatis).'],
        'Kode_Kegiatan' => ['usulan', true, 'code', 'Kode Kegiatan; harus milik Kode_Program.'],
        'Kode_Indikator_Kegiatan' => ['usulan', false, 'code', 'Kosongkan bila Kegiatan hanya punya satu indikator.'],
        'Kode_Subkegiatan' => ['usulan', true, 'code', 'Kode Subkegiatan; harus milik Kode_Kegiatan.'],
        'Kode_Indikator_Subkegiatan' => ['usulan', false, 'code', 'Kosongkan bila Subkegiatan hanya punya satu indikator.'],
        'KUA_Program' => ['usulan', true, 'rupiah', 'Pagu KUA PPAS Program (Rupiah, tanpa desimal).'],
        'KUA_Kegiatan' => ['usulan', true, 'rupiah', 'Pagu KUA PPAS Kegiatan.'],
        'KUA_Subkegiatan' => ['usulan', true, 'rupiah', 'Pagu KUA PPAS Subkegiatan.'],
        'Perubahan_Program' => ['usulan', false, 'rupiah', 'Pagu RAPBD/RKA Perubahan Program (wajib sebelum pengajuan).'],
        'Perubahan_Kegiatan' => ['usulan', false, 'rupiah', 'Pagu RAPBD/RKA Perubahan Kegiatan (wajib sebelum pengajuan).'],
        'Sumber_Dana' => ['usulan', false, 'text', 'Mis. DAU, DAK Fisik, PAD.'],
        'Pelaksana_SKPD' => ['usulan', false, 'text', 'Bidang/unit pelaksana.'],
        'Catatan' => ['usulan', false, 'text', 'Catatan untuk verifikator (wajib bila selisih Subkegiatan > 50% saat diajukan).'],
        'Uraian' => ['rincian', true, 'text', 'Uraian rincian anggaran.'],
        'Volume' => ['rincian', true, 'volume', 'Angka > 0, maksimal 2 desimal.'],
        'Satuan' => ['rincian', true, 'text', 'Satuan volume (mis. Unit, Paket, Ruang).'],
        'Harga_Satuan' => ['rincian', true, 'rupiah', 'Harga per satuan (Rupiah, tanpa desimal).'],
        'Jumlah' => ['rincian', false, 'rupiah', 'Opsional, dihitung ulang server (Volume × Harga_Satuan). Bila diisi harus sama.'],
        'Keterangan' => ['rincian', false, 'text', 'Keterangan rincian (opsional).'],
    ];

    /** Columns whose value identifies the master record, mapped to the entry field name. */
    protected const FIELD_COLUMN = [
        'tahun' => 'Tahun',
        'opd_id' => 'Kode_SKPD',
        'prioritas_nasional_id' => 'Kode_PN',
        'prioritas_provinsi_id' => 'Kode_PP',
        'prioritas_kabupaten_id' => 'Kode_PK',
        'program_id' => 'Kode_Program',
        'indikator_program_id' => 'Kode_Indikator_Program',
        'kegiatan_id' => 'Kode_Kegiatan',
        'indikator_kegiatan_id' => 'Kode_Indikator_Kegiatan',
        'subkegiatan_id' => 'Kode_Subkegiatan',
        'indikator_subkegiatan_id' => 'Kode_Indikator_Subkegiatan',
    ];

    // ------------------------------------------------------------ file checks

    /**
     * Content-based check (not the extension alone): MIME sniffing, a real OOXML
     * package and a bounded uncompressed size.
     */
    public static function assertSafeWorkbook(string $path): void
    {
        $fail = fn (string $message) => throw ValidationException::withMessages(['file' => [$message]]);

        if (filesize($path) === 0) {
            $fail('Berkas kosong (0 byte).');
        }

        if ($path === '' || ! is_file($path)) {
            $fail('Berkas unggahan tidak dapat dibaca server. Coba unggah ulang.');
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: '';
        if (! in_array($mime, self::ALLOWED_MIME, true)) {
            $fail("Isi berkas bukan Excel .xlsx (terdeteksi: {$mime}). Simpan ulang berkas sebagai Excel Workbook (.xlsx).");
        }

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            $fail('Berkas rusak atau bukan Excel .xlsx yang valid.');
        }

        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $total += (int) ($zip->statIndex($i)['size'] ?? 0);
        }
        $hasWorkbook = $zip->locateName('xl/workbook.xml') !== false && $zip->locateName('[Content_Types].xml') !== false;
        $hasMacros = $zip->locateName('xl/vbaProject.bin') !== false;
        $zip->close();

        if (! $hasWorkbook) {
            $fail('Berkas rusak atau bukan Excel .xlsx yang valid.');
        }
        if ($hasMacros) {
            $fail('Berkas berisi makro (VBA) dan tidak diizinkan. Gunakan template .xlsx tanpa makro.');
        }
        if ($total > self::MAX_UNCOMPRESSED_BYTES) {
            $fail('Isi berkas terlalu besar setelah diekstrak. Kurangi jumlah baris atau pisahkan berkas.');
        }
    }

    /**
     * Reads the data sheet into [rowNumber => [column => value]] after checking sheet and headers.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function readRows(string $path): array
    {
        $fail = fn (string $message) => throw ValidationException::withMessages(['file' => [$message]]);

        try {
            $reader = IOFactory::createReader('Xlsx');
            $sheetNames = $reader->listWorksheetNames($path);
        } catch (Throwable) {
            $fail('Berkas Excel rusak dan tidak dapat dibaca.');
        }

        if (! in_array(self::SHEET, $sheetNames, true)) {
            $fail('Sheet "'.self::SHEET.'" tidak ditemukan. Gunakan template resmi dari tombol Unduh Template.');
        }

        try {
            $reader->setReadDataOnly(true);
            $reader->setLoadSheetsOnly([self::SHEET]);
            $sheet = $reader->load($path)->getSheetByName(self::SHEET);
        } catch (Throwable) {
            $fail('Berkas Excel rusak dan tidak dapat dibaca.');
        }

        $highestRow = $sheet->getHighestDataRow();
        $highestCol = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());

        $headers = [];
        for ($col = 1; $col <= $highestCol; $col++) {
            $name = trim((string) self::cellValue($sheet, $col, 1));
            if ($name !== '') {
                $headers[$col] = self::LEGACY_HEADERS[$name] ?? $name;
            }
        }

        $missing = array_values(array_diff(array_keys(self::COLUMNS), $headers));
        if ($missing !== []) {
            $fail('Header kolom tidak sesuai template. Kolom tidak ditemukan: '.implode(', ', $missing).'. Unduh template terbaru lalu salin data Anda ke dalamnya.');
        }
        if (count($headers) !== count(array_unique($headers))) {
            $fail('Terdapat nama kolom ganda pada baris header.');
        }

        if ($highestRow - 1 > self::MAX_ROWS) {
            $fail('Jumlah baris melebihi batas '.self::MAX_ROWS.' baris per berkas. Pisahkan menjadi beberapa berkas.');
        }

        $columnIndex = array_flip(array_intersect($headers, array_keys(self::COLUMNS)));
        $rows = [];
        for ($row = 2; $row <= $highestRow; $row++) {
            $values = [];
            $hasValue = false;
            foreach (array_keys(self::COLUMNS) as $column) {
                $value = self::cellValue($sheet, $columnIndex[$column], $row);
                if (is_string($value)) {
                    $value = trim($value);
                }
                $values[$column] = $value === '' ? null : $value;
                $hasValue = $hasValue || $values[$column] !== null;
            }
            if ($hasValue) {
                $rows[$row] = $values;
            }
        }

        if ($rows === []) {
            $fail('Berkas tidak berisi data. Isi baris mulai baris ke-2 pada sheet '.self::SHEET.'.');
        }

        return $rows;
    }

    protected static function cellValue(Worksheet $sheet, int $col, int $row): mixed
    {
        $cell = $sheet->getCell([$col, $row]);
        try {
            $value = $cell->isFormula() ? ($cell->getOldCalculatedValue() ?? $cell->getCalculatedValue()) : $cell->getValue();
        } catch (Throwable) {
            return '#ERROR';
        }

        return $value instanceof RichText ? $value->getPlainText() : $value;
    }

    // -------------------------------------------------------------- validation

    /**
     * Validates every row and usulan. `payloads` (internal) holds ready-to-store data per valid usulan.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{rows: array<int, array<string, mixed>>, usulan: array<int, array<string, mixed>>, summary: array<string, int>, tahun: ?string, opd: ?Opd, payloads: array<int, array<string, mixed>>, can_import: bool}
     */
    public function validate(array $rows, User $user): array
    {
        $rowErrors = [];
        $addError = function (int $row, string $column, string $message, string $suggestion = '') use (&$rowErrors) {
            $rowErrors[$row][] = ['column' => $column, 'message' => $message, 'suggestion' => $suggestion];
        };

        // 1. Group rows by No_Usulan.
        $groups = [];
        foreach ($rows as $rowNumber => $values) {
            $no = $values['No_Usulan'] === null ? null : self::asCode($values['No_Usulan']);
            if ($no === null) {
                $addError($rowNumber, 'No_Usulan', 'No_Usulan wajib diisi.', 'Isi nomor usulan (mis. 1) untuk mengelompokkan baris rincian.');

                continue;
            }
            $groups[$no][] = $rowNumber;
        }

        if (count($groups) > self::MAX_USULAN) {
            throw ValidationException::withMessages(['file' => ['Jumlah usulan melebihi batas '.self::MAX_USULAN.' per berkas.']]);
        }

        $payloads = [];
        $usulanSummaries = [];
        $seenKeys = [];
        $fileTahun = null;
        $fileOpd = null;

        foreach ($groups as $no => $rowNumbers) {
            sort($rowNumbers);
            $first = $rowNumbers[0];
            $head = $rows[$first];

            // 2. Usulan-level values: blank on later rows inherits; a different value is an error.
            foreach ($rowNumbers as $rowNumber) {
                if ($rowNumber === $first) {
                    continue;
                }
                foreach (self::COLUMNS as $column => [$level]) {
                    if ($level !== 'usulan' || $column === 'No_Usulan') {
                        continue;
                    }
                    $value = $rows[$rowNumber][$column];
                    if ($value !== null && self::asCode($value) !== self::asCode($head[$column])) {
                        $addError($rowNumber, $column, "Nilai berbeda dengan baris {$first} pada usulan No {$no}.", "Kosongkan sel ini atau samakan dengan baris {$first}.");
                    }
                }
            }

            // 3. Usulan-level validation on the first row.
            [$attributes, $resolved] = $this->validateUsulan($head, $first, $user, $addError);

            if ($resolved['tahun'] !== null) {
                $fileTahun ??= $resolved['tahun'];
                if ($resolved['tahun'] !== $fileTahun) {
                    $addError($first, 'Tahun', 'Satu berkas hanya untuk satu tahun anggaran.', "Gunakan Tahun {$fileTahun} atau pisahkan ke berkas lain.");
                }
            }
            if ($resolved['opd'] !== null) {
                $fileOpd ??= $resolved['opd'];
                if ($resolved['opd']->id !== $fileOpd->id) {
                    $addError($first, 'Kode_SKPD', 'Satu berkas hanya untuk satu SKPD.', "Gunakan Kode_SKPD {$fileOpd->kode} atau pisahkan ke berkas lain.");
                }
            }

            // 4. Duplicates: Tahun + SKPD + Subkegiatan in the file or already in the database.
            if (isset($attributes['tahun'], $attributes['opd_id'], $attributes['subkegiatan_id'])) {
                $key = "{$attributes['tahun']}|{$attributes['opd_id']}|{$attributes['subkegiatan_id']}";
                if (isset($seenKeys[$key])) {
                    $addError($first, 'Kode_Subkegiatan', "Duplikat: Subkegiatan ini sudah diusulkan pada usulan No {$seenKeys[$key]} di berkas ini.", 'Gabungkan rinciannya ke satu No_Usulan.');
                } else {
                    $seenKeys[$key] = $no;
                }

                $existing = BudgetEntry::where('tahun', $attributes['tahun'])
                    ->where('opd_id', $attributes['opd_id'])
                    ->where('subkegiatan_id', $attributes['subkegiatan_id'])
                    ->first(['id', 'nomor_urut', 'status']);
                if ($existing) {
                    $addError($first, 'Kode_Subkegiatan', "Duplikat: sudah ada Usulan #{$existing->nomor_urut} (status {$existing->status}) untuk Subkegiatan ini.", 'Data lama tidak ditimpa. Hapus baris ini atau ubah usulan yang sudah ada melalui menu Input Data.');
                }
            }

            // 5. Rincian rows.
            if (count($rowNumbers) > self::MAX_RINCIAN_PER_USULAN) {
                $addError($first, 'No_Usulan', 'Rincian usulan melebihi '.self::MAX_RINCIAN_PER_USULAN.' baris.', 'Pisahkan menjadi beberapa usulan.');
            }

            $details = [];
            $seenRincian = [];
            $total = '0';
            foreach ($rowNumbers as $index => $rowNumber) {
                $detail = $this->validateRincian($rows[$rowNumber], $rowNumber, $addError);
                if ($detail === null) {
                    continue;
                }
                $signature = mb_strtolower($detail['uraian']).'|'.$detail['volume'].'|'.mb_strtolower($detail['satuan']).'|'.$detail['harga_satuan'];
                if (isset($seenRincian[$signature])) {
                    $addError($rowNumber, 'Uraian', "Rincian duplikat dengan baris {$seenRincian[$signature]}.", 'Gabungkan volumenya ke satu baris atau hapus baris ini.');
                }
                $seenRincian[$signature] = $rowNumber;
                $total = bcadd($total, (string) $detail['jumlah']);
                $details[] = [...$detail, 'urutan' => $index + 1];
            }
            if (bccomp($total, (string) BudgetEntryDetail::MAX_RUPIAH) > 0) {
                $addError($first, 'Harga_Satuan', 'Total rincian usulan melebihi batas Rp 999 triliun.', 'Periksa volume dan harga satuan.');
            }

            $groupHasErrors = collect($rowNumbers)->contains(fn ($r) => ! empty($rowErrors[$r]));
            if (! $groupHasErrors) {
                $payloads[$no] = ['attributes' => $attributes, 'details' => $details, 'rows' => $rowNumbers];
            }

            $sub = $resolved['subkegiatan'];
            $usulanSummaries[] = [
                'no_usulan' => (string) $no,
                'rows' => $rowNumbers,
                'kode_subkegiatan' => $sub?->kode ?? self::asCode($head['Kode_Subkegiatan']),
                'nama_subkegiatan' => $sub?->nama,
                'jumlah_rincian' => count($rowNumbers),
                'total_rincian' => $groupHasErrors ? null : (int) $total,
                'valid' => ! $groupHasErrors,
            ];
        }

        // Rows of an invalid usulan are reported as invalid too (all-or-nothing per usulan).
        $result = [];
        $invalidUsulanRows = [];
        foreach ($usulanSummaries as $summary) {
            if (! $summary['valid']) {
                foreach ($summary['rows'] as $r) {
                    $invalidUsulanRows[$r] = $summary['no_usulan'];
                }
            }
        }

        foreach ($rows as $rowNumber => $values) {
            $errors = $rowErrors[$rowNumber] ?? [];
            if ($errors === [] && isset($invalidUsulanRows[$rowNumber])) {
                $errors[] = [
                    'column' => 'No_Usulan',
                    'message' => "Baris ini valid, tetapi usulan No {$invalidUsulanRows[$rowNumber]} memiliki kesalahan di baris lain.",
                    'suggestion' => 'Perbaiki baris lain pada usulan yang sama.',
                ];
            }
            $result[] = [
                'row_number' => $rowNumber,
                'no_usulan' => $values['No_Usulan'] === null ? null : self::asCode($values['No_Usulan']),
                'values' => array_map(fn ($v) => is_float($v) && floor($v) == $v ? (int) $v : $v, $values),
                'status' => $errors === [] ? 'valid' : 'invalid',
                'errors' => $errors,
            ];
        }

        $invalidRows = collect($result)->where('status', 'invalid')->count();
        $validUsulan = collect($usulanSummaries)->where('valid', true)->count();

        return [
            'rows' => $result,
            'usulan' => $usulanSummaries,
            'summary' => [
                'total_rows' => count($result),
                'valid_rows' => count($result) - $invalidRows,
                'invalid_rows' => $invalidRows,
                'total_usulan' => count($usulanSummaries),
                'valid_usulan' => $validUsulan,
                'invalid_usulan' => count($usulanSummaries) - $validUsulan,
            ],
            'tahun' => $fileTahun,
            'opd' => $fileOpd,
            'payloads' => $payloads,
            'can_import' => $invalidRows === 0 && $usulanSummaries !== [],
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{0: array<string, mixed>, 1: array{tahun: ?string, opd: ?Opd, subkegiatan: ?Subkegiatan}}
     */
    protected function validateUsulan(array $row, int $rowNumber, User $user, callable $addError): array
    {
        $attributes = [];
        $resolved = ['tahun' => null, 'opd' => null, 'subkegiatan' => null];
        $refHint = 'Lihat sheet Referensi_Master pada template.';

        foreach (self::COLUMNS as $column => [$level, $required]) {
            if ($level === 'usulan' && $required && $row[$column] === null && $column !== 'No_Usulan') {
                $addError($rowNumber, $column, "{$column} wajib diisi pada baris pertama usulan.", '');
            }
        }

        $tahun = $row['Tahun'] === null ? null : self::asCode($row['Tahun']);
        if ($tahun !== null) {
            if (! preg_match('/^\d{4}$/', $tahun)) {
                $addError($rowNumber, 'Tahun', 'Tahun harus 4 digit angka.', 'Contoh: 2026.');
                $tahun = null;
            } elseif (! TahunAnggaran::where('tahun', $tahun)->where('status', 'Aktif')->exists()) {
                $addError($rowNumber, 'Tahun', "Tahun anggaran {$tahun} tidak aktif atau tidak terdaftar.", 'Gunakan tahun anggaran yang aktif.');
                $tahun = null;
            }
        }
        $resolved['tahun'] = $tahun;
        if ($tahun !== null) {
            $attributes['tahun'] = $tahun;
        }

        if ($row['Kode_SKPD'] !== null) {
            $code = self::asCode($row['Kode_SKPD']);
            $opd = Opd::where('status', 'Aktif')->where(fn ($q) => $q->where('kode', $code)->orWhere('singkatan', $code))->first();
            if (! $opd) {
                $addError($rowNumber, 'Kode_SKPD', "Kode SKPD \"{$code}\" tidak ditemukan atau tidak aktif.", $refHint);
            } elseif ($user->role_id === 'OPERATOR' && (int) $opd->id !== (int) $user->opd_id) {
                $addError($rowNumber, 'Kode_SKPD', "SKPD \"{$code}\" di luar penugasan akun Anda.", 'Operator hanya dapat mengimpor data SKPD sendiri.');
            } else {
                $resolved['opd'] = $opd;
                $attributes['opd_id'] = $opd->id;
            }
        }

        // Master codes (looked up within the file's fiscal year).
        $lookups = [
            'prioritas_nasional_id' => [PrioritasNasional::class, 'Kode_PN', 'Prioritas Nasional'],
            'prioritas_provinsi_id' => [PrioritasProvinsi::class, 'Kode_PP', 'Prioritas Provinsi'],
            'prioritas_kabupaten_id' => [PrioritasKabupaten::class, 'Kode_PK', 'Prioritas Kabupaten'],
            'program_id' => [Program::class, 'Kode_Program', 'Program'],
            'kegiatan_id' => [Kegiatan::class, 'Kode_Kegiatan', 'Kegiatan'],
            'subkegiatan_id' => [Subkegiatan::class, 'Kode_Subkegiatan', 'Subkegiatan'],
        ];
        $models = [];
        foreach ($lookups as $field => [$model, $column, $label]) {
            if ($row[$column] === null || $tahun === null) {
                continue;
            }
            $code = self::asCode($row[$column]);
            /** @var Model|null $found */
            $found = $model::where('kode', $code)->where('tahun', $tahun)->first();
            if (! $found) {
                $addError($rowNumber, $column, "Kode {$label} \"{$code}\" tidak ditemukan di master tahun {$tahun}.", $refHint);

                continue;
            }
            $models[$field] = $found;
            $attributes[$field] = $found->id;
        }
        $resolved['subkegiatan'] = $models['subkegiatan_id'] ?? null;

        // Indicators: given code, or the single indicator of the parent when left blank.
        foreach ([
            'indikator_program_id' => ['Kode_Indikator_Program', 'Program', 'program_id'],
            'indikator_kegiatan_id' => ['Kode_Indikator_Kegiatan', 'Kegiatan', 'kegiatan_id'],
            'indikator_subkegiatan_id' => ['Kode_Indikator_Subkegiatan', 'Subkegiatan', 'subkegiatan_id'],
        ] as $field => [$column, $tingkat, $parentField]) {
            if ($tahun === null) {
                continue;
            }
            if ($row[$column] !== null) {
                $code = self::asCode($row[$column]);
                $indikator = Indikator::where('kode', $code)->where('tahun', $tahun)->first();
                if (! $indikator) {
                    $addError($rowNumber, $column, "Kode indikator \"{$code}\" tidak ditemukan di master tahun {$tahun}.", $refHint);
                } else {
                    $attributes[$field] = $indikator->id;
                }
            } elseif (isset($models[$parentField])) {
                $candidates = Indikator::where('tahun', $tahun)->where('tingkat', $tingkat)->where('referensi_id', $models[$parentField]->id)->pluck('id');
                $attributes[$field] = $candidates->count() === 1 ? $candidates->first() : null;
            }
        }

        // Nominal values.
        foreach ([
            'kua_ppas_program' => 'KUA_Program',
            'kua_ppas_kegiatan' => 'KUA_Kegiatan',
            'kua_ppas_subkegiatan' => 'KUA_Subkegiatan',
            'rapbd_program' => 'Perubahan_Program',
            'rapbd_kegiatan' => 'Perubahan_Kegiatan',
        ] as $field => $column) {
            if ($row[$column] === null) {
                $attributes[$field] = null;

                continue;
            }
            $amount = self::asRupiah($row[$column]);
            if ($amount === null) {
                $addError($rowNumber, $column, "{$column} harus angka Rupiah bulat ≥ 0 dan ≤ 999 triliun.", 'Hapus desimal, titik ribuan, dan teks "Rp".');
            } else {
                $attributes[$field] = $amount;
            }
        }

        foreach (['sumber_dana' => ['Sumber_Dana', 255], 'pelaksana_opd' => ['Pelaksana_SKPD', 255], 'catatan_operator' => ['Catatan', 5000]] as $field => [$column, $max]) {
            $text = $row[$column] === null ? null : (string) $row[$column];
            if ($text !== null && mb_strlen($text) > $max) {
                $addError($rowNumber, $column, "{$column} maksimal {$max} karakter.", 'Persingkat isi sel.');
            }
            $attributes[$field] = $text;
        }

        // Relations (same rules as manual input), only when every code resolved.
        $complete = $tahun !== null && isset($attributes['opd_id']) && count($models) === count($lookups);
        if ($complete) {
            foreach ($this->hierarchyIssues($attributes) as $field => $messages) {
                foreach ($messages as $message) {
                    $addError($rowNumber, self::FIELD_COLUMN[$field] ?? $field, $message, 'Pastikan kode mengikuti induknya sesuai sheet Referensi_Master.');
                }
            }
        }

        return [$attributes, $resolved];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>|null
     */
    protected function validateRincian(array $row, int $rowNumber, callable $addError): ?array
    {
        $ok = true;
        $uraian = $row['Uraian'] === null ? '' : trim((string) $row['Uraian']);
        $satuan = $row['Satuan'] === null ? '' : trim((string) $row['Satuan']);

        if ($uraian === '') {
            $addError($rowNumber, 'Uraian', 'Uraian wajib diisi.', 'Tuliskan uraian rincian anggaran.');
            $ok = false;
        } elseif (mb_strlen($uraian) > 500) {
            $addError($rowNumber, 'Uraian', 'Uraian maksimal 500 karakter.', 'Persingkat uraian.');
            $ok = false;
        }

        $volume = self::asVolume($row['Volume']);
        if ($volume === null) {
            $addError($rowNumber, 'Volume', 'Volume harus angka > 0 dengan maksimal 2 desimal.', 'Contoh: 4 atau 2,5.');
            $ok = false;
        }

        if ($satuan === '') {
            $addError($rowNumber, 'Satuan', 'Satuan wajib diisi.', 'Contoh: Unit, Paket, Ruang.');
            $ok = false;
        } elseif (mb_strlen($satuan) > 50) {
            $addError($rowNumber, 'Satuan', 'Satuan maksimal 50 karakter.', '');
            $ok = false;
        }

        $harga = $row['Harga_Satuan'] === null ? null : self::asRupiah($row['Harga_Satuan']);
        if ($harga === null) {
            $addError($rowNumber, 'Harga_Satuan', 'Harga_Satuan wajib angka Rupiah bulat ≥ 0.', 'Hapus desimal, titik ribuan, dan teks "Rp".');
            $ok = false;
        }

        $keterangan = $row['Keterangan'] === null ? null : trim((string) $row['Keterangan']);
        if ($keterangan !== null && mb_strlen($keterangan) > 1000) {
            $addError($rowNumber, 'Keterangan', 'Keterangan maksimal 1000 karakter.', '');
            $ok = false;
        }

        if (! $ok) {
            return null;
        }

        $jumlah = BudgetEntryDetail::calculateJumlah($volume, $harga);
        if (bccomp($jumlah, (string) BudgetEntryDetail::MAX_RUPIAH) > 0) {
            $addError($rowNumber, 'Harga_Satuan', 'Jumlah baris melebihi batas Rp 999 triliun.', 'Periksa volume dan harga satuan.');

            return null;
        }

        if ($row['Jumlah'] !== null) {
            $given = self::asRupiah($row['Jumlah']);
            if ($given === null || (string) $given !== $jumlah) {
                $addError($rowNumber, 'Jumlah', 'Jumlah tidak sama dengan Volume × Harga_Satuan (Rp '.number_format((int) $jumlah, 0, ',', '.').').', 'Kosongkan kolom Jumlah atau isi '.$jumlah.'.');

                return null;
            }
        }

        return [
            'uraian' => $uraian,
            'volume' => $volume,
            'satuan' => $satuan,
            'harga_satuan' => $harga,
            'jumlah' => (int) $jumlah,
            'keterangan' => $keterangan === '' ? null : $keterangan,
        ];
    }

    // ---------------------------------------------------------- value parsing

    /** Codes and texts as strings; whole numbers without ".0". */
    public static function asCode(mixed $value): string
    {
        if (is_float($value) && floor($value) == $value) {
            return (string) (int) $value;
        }

        return trim((string) $value);
    }

    /** Whole Rupiah ≥ 0 (numeric cell or digits with optional "Rp"/thousand dots), else null. */
    public static function asRupiah(mixed $value): ?int
    {
        if (is_int($value)) {
            $amount = $value;
        } elseif (is_float($value)) {
            if (floor($value) != $value) {
                return null;
            }
            $amount = (int) $value;
        } else {
            $text = preg_replace('/^rp\.?\s*/i', '', trim((string) $value));
            $text = str_replace([' ', '.'], '', $text);
            if (! preg_match('/^\d{1,15}$/', $text)) {
                return null;
            }
            $amount = (int) $text;
        }

        return $amount >= 0 && $amount <= BudgetEntryDetail::MAX_RUPIAH ? $amount : null;
    }

    /** Positive volume with at most 2 decimals as a decimal string ("2.5"), else null. */
    public static function asVolume(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (is_int($value)) {
            $text = (string) $value;
        } elseif (is_float($value)) {
            if (abs(round($value, 2) - $value) > 1e-9) {
                return null;
            }
            $text = rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
        } else {
            $text = str_replace(',', '.', trim((string) $value));
        }

        if (! preg_match('/^\d{1,13}(\.\d{1,2})?$/', $text) || preg_match('/^0+(\.0+)?$/', $text)) {
            return null;
        }

        return $text;
    }

    // ------------------------------------------------------------- templates

    /**
     * Official template built from the live master data (no invented codes).
     */
    public static function template(User $user, string $tahun): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()->setTitle('Template Import RAPBD/RKA Perubahan')->setCreator('Aplikasi RAPBD/RKA Perubahan');

        $guide = $spreadsheet->getActiveSheet()->setTitle('Petunjuk');
        $data = $spreadsheet->createSheet()->setTitle(self::SHEET);
        $ref = $spreadsheet->createSheet()->setTitle('Referensi_Master');

        $opdQuery = Opd::where('status', 'Aktif');
        if ($user->role_id === 'OPERATOR') {
            $opdQuery->whereKey($user->opd_id);
        }
        $opds = $opdQuery->orderBy('kode')->get();
        $opdIds = $opds->pluck('id');

        $programs = Program::where('tahun', $tahun)->where('status', 'Aktif')
            ->where(fn ($q) => $q->whereNull('opd_id')->orWhereIn('opd_id', $opdIds))->orderBy('kode')->get();
        $kegiatans = Kegiatan::where('tahun', $tahun)->where('status', 'Aktif')->whereIn('program_id', $programs->pluck('id'))->orderBy('kode')->get();
        $subs = Subkegiatan::where('tahun', $tahun)->where('status', 'Aktif')->whereIn('kegiatan_id', $kegiatans->pluck('id'))->orderBy('kode')->get();
        $pns = PrioritasNasional::where('tahun', $tahun)->where('status', 'Aktif')->orderBy('kode')->get();
        $pps = PrioritasProvinsi::where('tahun', $tahun)->where('status', 'Aktif')->orderBy('kode')->get();
        $pks = PrioritasKabupaten::where('tahun', $tahun)->where('status', 'Aktif')->orderBy('kode')->get();
        $indikators = Indikator::where('tahun', $tahun)->whereIn('tingkat', ['Program', 'Kegiatan', 'Subkegiatan'])->orderBy('kode')->get();

        // --- Petunjuk
        $lines = [
            ['TEMPLATE IMPORT DATA ANGGARAN RAPBD/RKA PERUBAHAN TAHUN '.$tahun],
            [''],
            ['Cara mengisi:'],
            ['1. Isi data pada sheet "'.self::SHEET.'" mulai baris ke-2. Jangan mengubah nama sheet atau baris header.'],
            ['2. Satu baris = satu rincian anggaran. Baris dengan No_Usulan sama membentuk SATU usulan.'],
            ['3. Kolom tingkat usulan (Tahun s.d. Catatan) cukup diisi pada baris pertama usulan; baris berikutnya boleh dikosongkan.'],
            ['4. Kode master wajib sesuai sheet "Referensi_Master" (kode dari database aplikasi, tahun '.$tahun.').'],
            ['5. Nominal Rupiah ditulis angka bulat tanpa titik/desimal. Volume maksimal 2 desimal.'],
            ['6. Kolom Jumlah dihitung ulang oleh server (Volume × Harga_Satuan). Total rincian menjadi Pagu RAPBD/RKA Perubahan Subkegiatan.'],
            ['7. Unggah berkas, periksa hasil validasi pada pratinjau, lalu konfirmasi. Import hanya dapat dikonfirmasi bila SELURUH baris valid.'],
            ['8. Usulan dengan Tahun + SKPD + Subkegiatan yang sudah ada tidak diimpor ulang (data lama tidak ditimpa).'],
            ['9. Data hasil import tersimpan sebagai Draft dan diajukan melalui menu Input/Daftar Data.'],
            ['Batas: '.self::MAX_ROWS.' baris, '.self::MAX_USULAN.' usulan, '.self::MAX_RINCIAN_PER_USULAN.' rincian per usulan, ukuran berkas '.(self::MAX_FILE_KB / 1024).' MB, format .xlsx tanpa makro.'],
            [''],
            ['Kolom', 'Tingkat', 'Wajib', 'Keterangan'],
        ];
        foreach (self::COLUMNS as $column => [$level, $required, , $help]) {
            $lines[] = [$column, $level === 'usulan' ? 'Usulan' : 'Rincian', $required ? 'Ya' : 'Tidak', $help];
        }
        $guide->fromArray($lines, null, 'A1');
        $guide->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $guide->getStyle('A15:D15')->getFont()->setBold(true);
        $guide->getColumnDimension('A')->setWidth(30);
        $guide->getColumnDimension('B')->setWidth(10);
        $guide->getColumnDimension('C')->setWidth(8);
        $guide->getColumnDimension('D')->setWidth(95);

        // --- Data sheet: headers, formats, validation and one real sample usulan
        $columns = array_keys(self::COLUMNS);
        $data->fromArray([$columns], null, 'A1');
        $lastCol = Coordinate::stringFromColumnIndex(count($columns));
        $data->getStyle("A1:{$lastCol}1")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $data->getStyle("A1:{$lastCol}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('0F213E');
        $data->freezePane('A2');

        $col = fn (string $name) => Coordinate::stringFromColumnIndex(array_search($name, $columns, true) + 1);
        foreach (self::COLUMNS as $column => [, , $type]) {
            $letter = $col($column);
            $data->getColumnDimension($letter)->setWidth(match ($type) {
                'text' => 28,
                'rupiah' => 18,
                default => 16,
            });
            $range = "{$letter}2:{$letter}".(self::MAX_ROWS + 1);
            match ($type) {
                'code', 'year' => $data->getStyle($range)->getNumberFormat()->setFormatCode('@'),
                'rupiah' => $data->getStyle($range)->getNumberFormat()->setFormatCode('#,##0'),
                'volume' => $data->getStyle($range)->getNumberFormat()->setFormatCode('0.##'),
                default => null,
            };
            if ($type === 'rupiah' || $type === 'volume') {
                $data->getDataValidation($range)->setType($type === 'rupiah' ? DataValidation::TYPE_WHOLE : DataValidation::TYPE_DECIMAL)
                    ->setOperator(DataValidation::OPERATOR_BETWEEN)
                    ->setFormula1($type === 'rupiah' ? '0' : '0.01')
                    ->setFormula2('999999999999999')
                    ->setAllowBlank(true)
                    ->setShowErrorMessage(true)
                    ->setErrorTitle('Nilai tidak valid')
                    ->setError($type === 'rupiah' ? 'Isi angka Rupiah bulat ≥ 0.' : 'Isi angka > 0 (maks. 2 desimal).');
            }
        }
        $data->getStyle($col('Jumlah').'2:'.$col('Jumlah').(self::MAX_ROWS + 1))->getFont()->getColor()->setRGB('64748B');

        $sample = self::sampleUsulan($tahun, $opds, $programs, $kegiatans, $subs, $pns, $pps, $pks, $indikators);
        if ($sample !== null) {
            $data->fromArray($sample, null, 'A2', true);
            foreach ([2, 3] as $r) {
                $data->setCellValue($col('Jumlah').$r, '='.$col('Volume').$r.'*'.$col('Harga_Satuan').$r);
            }
        }

        // --- Reference sheet (live master data)
        $refRows = [['Kategori', 'Kode', 'Nama', 'Kode_Induk', 'Keterangan']];
        foreach ($opds as $o) {
            $refRows[] = ['SKPD (Kode_SKPD)', $o->kode, $o->nama, '-', 'Singkatan: '.($o->singkatan ?: '-')];
        }
        foreach ($pns as $p) {
            $refRows[] = ['Prioritas Nasional (Kode_PN)', $p->kode, $p->nama, '-', ''];
        }
        foreach ($pps as $p) {
            $refRows[] = ['Prioritas Provinsi (Kode_PP)', $p->kode, $p->nama, $pns->firstWhere('id', $p->prioritas_nasional_id)?->kode ?? '-', ''];
        }
        foreach ($pks as $p) {
            $refRows[] = ['Prioritas Kabupaten (Kode_PK)', $p->kode, $p->nama, $pps->firstWhere('id', $p->prioritas_provinsi_id)?->kode ?? '-', ''];
        }
        foreach ($programs as $p) {
            $refRows[] = ['Program (Kode_Program)', $p->kode, $p->nama, $opds->firstWhere('id', $p->opd_id)?->kode ?? 'Semua SKPD', ''];
        }
        foreach ($kegiatans as $k) {
            $refRows[] = ['Kegiatan (Kode_Kegiatan)', $k->kode, $k->nama, $programs->firstWhere('id', $k->program_id)?->kode ?? '-', ''];
        }
        foreach ($subs as $s) {
            $refRows[] = ['Subkegiatan (Kode_Subkegiatan)', $s->kode, $s->nama, $kegiatans->firstWhere('id', $s->kegiatan_id)?->kode ?? '-', 'Satuan standar: '.($s->satuan_default ?: '-')];
        }
        $parentOf = ['Program' => $programs, 'Kegiatan' => $kegiatans, 'Subkegiatan' => $subs];
        foreach ($indikators as $i) {
            $parent = $parentOf[$i->tingkat]->firstWhere('id', $i->referensi_id);
            if (! $parent) {
                continue;
            }
            $refRows[] = ["Indikator {$i->tingkat} (Kode_Indikator_{$i->tingkat})", $i->kode, $i->nama, $parent->kode, trim('Target: '.($i->target ?: '-').' '.($i->satuan ?: ''))];
        }
        $ref->fromArray($refRows, null, 'A1', true);
        $ref->getStyle('A1:E1')->getFont()->setBold(true);
        $ref->getStyle('B:B')->getNumberFormat()->setFormatCode('@');
        $ref->getStyle('D:D')->getNumberFormat()->setFormatCode('@');
        foreach (['A' => 36, 'B' => 24, 'C' => 70, 'D' => 20, 'E' => 34] as $letter => $width) {
            $ref->getColumnDimension($letter)->setWidth($width);
        }
        $ref->setAutoFilter('A1:E'.count($refRows));

        $spreadsheet->setActiveSheetIndex(1);

        return $spreadsheet;
    }

    /**
     * Two sample rincian rows for one consistent usulan, using real master codes
     * (PK→PP→PN chain and SKPD Program→Kegiatan→Subkegiatan). Null when the master data is incomplete.
     *
     * @return array<int, array<int, mixed>>|null
     */
    protected static function sampleUsulan(string $tahun, $opds, $programs, $kegiatans, $subs, $pns, $pps, $pks, $indikators): ?array
    {
        $sub = null;
        $keg = null;
        $prog = null;
        foreach ($subs as $s) {
            $k = $kegiatans->firstWhere('id', $s->kegiatan_id);
            $p = $k ? $programs->firstWhere('id', $k->program_id) : null;
            if ($p && ($p->opd_id === null || $opds->firstWhere('id', $p->opd_id))) {
                [$sub, $keg, $prog] = [$s, $k, $p];
                break;
            }
        }
        $pk = $pks->first(fn ($x) => ($pp = $pps->firstWhere('id', $x->prioritas_provinsi_id)) && $pns->firstWhere('id', $pp->prioritas_nasional_id));
        $opd = $prog?->opd_id ? $opds->firstWhere('id', $prog->opd_id) : $opds->first();
        if (! $sub || ! $pk || ! $opd) {
            return null;
        }
        $pp = $pps->firstWhere('id', $pk->prioritas_provinsi_id);
        $pn = $pns->firstWhere('id', $pp->prioritas_nasional_id);
        $ind = fn (string $tingkat, int $refId) => $indikators->where('tingkat', $tingkat)->where('referensi_id', $refId)->first()?->kode;
        $satuan = $sub->satuan_default ?: 'Unit';

        $first = [
            '1', $tahun, $opd->kode, $pn->kode, $pp->kode, $pk->kode,
            $prog->kode, $ind('Program', $prog->id), $keg->kode, $ind('Kegiatan', $keg->id), $sub->kode, $ind('Subkegiatan', $sub->id),
            1000000000, 500000000, 200000000, 1050000000, 520000000,
            'DAU', 'Bidang terkait', 'Contoh, ganti dengan data Anda',
            'Contoh rincian 1', 2, $satuan, 75000000, null, null,
        ];
        $second = array_fill(0, count($first), null);
        $second[0] = '1';
        $second[20] = 'Contoh rincian 2';
        $second[21] = 1;
        $second[22] = 'Paket';
        $second[23] = 60000000;

        return [$first, $second];
    }

    /**
     * Error report: one line per problem, with the original key values of the row.
     */
    public static function errorReport(ImportHistory $history): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet()->setTitle('Laporan_Kesalahan');
        $lines = [['Baris_Excel', 'No_Usulan', 'Kolom', 'Kesalahan', 'Saran_Perbaikan', 'Kode_Subkegiatan', 'Uraian', 'Volume', 'Harga_Satuan']];

        foreach ($history->rows()->where('status', 'invalid')->get() as $row) {
            foreach ($row->errors ?? [] as $error) {
                $raw = $row->raw_data;
                $lines[] = [
                    $row->row_number, $row->no_usulan, $error['column'] ?? '', $error['message'] ?? '', $error['suggestion'] ?? '',
                    $raw['Kode_Subkegiatan'] ?? '', $raw['Uraian'] ?? '', $raw['Volume'] ?? '', $raw['Harga_Satuan'] ?? '',
                ];
            }
        }
        if (count($lines) === 1) {
            $lines[] = ['-', '-', '-', 'Tidak ada kesalahan.', '', '', '', '', ''];
        }

        $sheet->fromArray($lines, null, 'A1', true);
        $sheet->getStyle('A1:I1')->getFont()->setBold(true);
        foreach (['A' => 12, 'B' => 11, 'C' => 24, 'D' => 70, 'E' => 60, 'F' => 22, 'G' => 32, 'H' => 10, 'I' => 16] as $letter => $width) {
            $sheet->getColumnDimension($letter)->setWidth($width);
        }
        $sheet->freezePane('A2');

        $summary = $spreadsheet->createSheet()->setTitle('Ringkasan');
        $summary->fromArray([
            ['Berkas', $history->file_name],
            ['Status', $history->status],
            ['Total baris', $history->total_rows],
            ['Baris valid', $history->valid_rows],
            ['Baris bermasalah', $history->invalid_rows],
            ['Total usulan', $history->total_usulan],
            ['Usulan diimpor', $history->imported_usulan],
        ], null, 'A1', true);
        $summary->getColumnDimension('A')->setWidth(20);
        $summary->getColumnDimension('B')->setWidth(50);

        return $spreadsheet;
    }
}
