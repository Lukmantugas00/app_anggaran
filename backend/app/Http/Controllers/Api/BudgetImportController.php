<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\BudgetEntryDetail;
use App\Models\ImportHistory;
use App\Models\ImportRow;
use App\Models\Setting;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Import Excel (FASE 5): template → unggah & pratinjau → konfirmasi → riwayat.
 *
 * - Berkas diperiksa berdasarkan isi (MIME, paket OOXML, tanpa makro, batas ukuran) lalu
 *   disimpan di storage privat (storage/app/private/imports), tidak di direktori publik.
 * - Konfirmasi membaca ulang berkas yang tersimpan dan memvalidasi ulang di server; data
 *   dari klien tidak dipakai. Semua-atau-tidak dalam satu transaksi database.
 */
class BudgetImportController extends Controller
{
    use ManagesBudgetEntries;

    protected const DISK = 'local';

    public function template(Request $request): StreamedResponse
    {
        $request->validate(['tahun' => 'nullable|string|size:4']);
        $tahun = $request->query('tahun') ?: (string) (Setting::find('fiscal_year')?->value ?? now()->year);

        $spreadsheet = BudgetImportWorkbook::template($request->user(), $tahun);
        $this->log($request, 'Unduh Template Import', null, 'info', "Template tahun {$tahun}");

        return $this->download($spreadsheet, "Template_Import_Anggaran_{$tahun}.xlsx");
    }

    public function preview(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:'.BudgetImportWorkbook::MAX_FILE_KB, 'extensions:xlsx'],
        ], [
            'file.required' => 'Pilih berkas Excel (.xlsx) yang akan diimpor.',
            'file.file' => 'Berkas gagal diunggah. Coba lagi.',
            'file.uploaded' => 'Berkas gagal diunggah (melebihi batas ukuran server). Maksimal '.(BudgetImportWorkbook::MAX_FILE_KB / 1024).' MB.',
            'file.max' => 'Ukuran berkas maksimal '.(BudgetImportWorkbook::MAX_FILE_KB / 1024).' MB.',
            'file.extensions' => 'Format tidak didukung. Hanya berkas Excel .xlsx.',
        ]);

        $user = $request->user();
        $upload = $request->file('file');
        $originalName = mb_substr(basename($upload->getClientOriginalName()), 0, 255);

        // Stored privately under a random name first, then inspected; a rejected file is deleted
        // right away. The upload is copied as a stream from its temp *pathname*: under PHP-CGI on
        // Windows realpath() of C:\Windows\Temp can fail, which breaks UploadedFile::storeAs().
        $storedPath = 'imports/'.now()->format('Y/m').'/'.Str::uuid()->toString().'.xlsx';
        $stream = @fopen($upload->getPathname(), 'rb');
        $written = $stream !== false && Storage::disk(self::DISK)->writeStream($storedPath, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }
        if (! $written) {
            throw ValidationException::withMessages(['file' => ['Berkas gagal disimpan di server. Coba lagi.']]);
        }
        $absolutePath = Storage::disk(self::DISK)->path($storedPath);

        try {
            BudgetImportWorkbook::assertSafeWorkbook($absolutePath);
        } catch (ValidationException $e) {
            Storage::disk(self::DISK)->delete($storedPath);
            $this->log($request, 'Upload Excel Ditolak', null, 'warning', "{$originalName}: ".$e->validator->errors()->first('file'), category: 'import');
            throw $e;
        }

        $history = ImportHistory::create([
            'file_name' => $originalName,
            'file_path' => $storedPath,
            'file_hash' => hash_file('sha256', $absolutePath),
            'file_size' => $upload->getSize(),
            'uploaded_by' => $user->id,
            'opd_id' => $user->opd_id,
            'uploaded_at' => now(),
            'total_rows' => 0,
            'valid_rows' => 0,
            'invalid_rows' => 0,
            'status' => 'Pratinjau',
        ]);

        try {
            $rows = BudgetImportWorkbook::readRows($absolutePath);
            $result = (new BudgetImportWorkbook)->validate($rows, $user);
        } catch (ValidationException $e) {
            $reason = $e->validator->errors()->first('file');
            $history->update(['status' => 'Gagal', 'failure_reason' => $reason]);
            $this->log($request, 'Validasi Excel Gagal', $history, 'warning', $reason, category: 'import');
            throw ValidationException::withMessages(['file' => [$reason]]);
        }

        $this->storeValidation($history, $result);
        $this->log(
            $request, 'Upload & Validasi Excel', $history, $result['can_import'] ? 'info' : 'warning',
            "{$result['summary']['valid_rows']} dari {$result['summary']['total_rows']} baris valid; {$result['summary']['total_usulan']} usulan",
            category: 'import',
        );

        return response()->json(['data' => $this->present($history->fresh(['uploader', 'opd']), $result)], 201);
    }

    public function confirm(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        try {
            $outcome = DB::transaction(function () use ($user, $id) {
                // Row lock: a second confirmation waits, then sees the final status (no double import).
                $history = ImportHistory::lockForUpdate()->findOrFail($id);
                $this->ensureUploader($history, $user);

                if ($history->status !== 'Pratinjau') {
                    abort(response()->json(['message' => "Import ini sudah berstatus {$history->status} dan tidak dapat dikonfirmasi lagi."], 409));
                }
                if (! $history->file_path || ! Storage::disk(self::DISK)->exists($history->file_path)) {
                    abort(response()->json(['message' => 'Berkas import tidak ditemukan. Unggah ulang berkas.'], 422));
                }

                // Re-read and re-validate on the server: master data may have changed since the preview.
                $rows = BudgetImportWorkbook::readRows(Storage::disk(self::DISK)->path($history->file_path));
                $result = (new BudgetImportWorkbook)->validate($rows, $user);
                $this->storeValidation($history, $result);

                if (! $result['can_import']) {
                    $history->update(['status' => 'Gagal', 'failure_reason' => 'Validasi ulang menemukan '.$result['summary']['invalid_rows'].' baris bermasalah. Tidak ada data yang disimpan.']);

                    return ['ok' => false, 'history' => $history, 'result' => $result];
                }

                $created = 0;
                foreach (array_chunk($result['payloads'], 50, true) as $chunk) {
                    foreach ($chunk as $payload) {
                        $total = array_sum(array_column($payload['details'], 'jumlah'));
                        $entry = $this->createEntry([...$payload['attributes'], 'rapbd_subkegiatan' => $total], $user);

                        $now = now();
                        BudgetEntryDetail::insert(array_map(fn (array $d) => [
                            ...$d, 'budget_entry_id' => $entry->id, 'created_at' => $now, 'updated_at' => $now,
                        ], $payload['details']));

                        ImportRow::where('import_history_id', $history->id)
                            ->whereIn('row_number', $payload['rows'])
                            ->update(['budget_entry_id' => $entry->id]);

                        ActivityLog::create([
                            'timestamp' => now(),
                            'user_id' => $user->id,
                            'user_name' => $user->name,
                            'user_role' => $user->role_id,
                            'action' => 'Buat Data Anggaran (Import)',
                            'module' => 'Pengelolaan Data',
                            'detail' => "Usulan #{$entry->nomor_urut} dari berkas {$history->file_name}",
                            'severity' => 'info',
                            'category' => 'import',
                            'record_id' => (string) $entry->id,
                            'record_label' => "Usulan #{$entry->nomor_urut}",
                            'target_route' => 'data-draft',
                            'new_values' => $this->snapshot($entry),
                            'notes' => "Import #{$history->id}",
                        ]);
                        $created++;
                    }
                }

                $history->update([
                    'status' => 'Selesai',
                    'confirmed_at' => now(),
                    'imported_usulan' => $created,
                    'failure_reason' => null,
                ]);

                return ['ok' => true, 'history' => $history, 'result' => $result];
            });
        } catch (ValidationException|HttpException|HttpResponseException $e) {
            throw $e;
        } catch (Throwable $e) {
            // Everything inside the transaction was rolled back: nothing was stored.
            report($e);
            $history = ImportHistory::find($id);
            if ($history && $history->status === 'Pratinjau') {
                $history->update(['status' => 'Gagal', 'failure_reason' => 'Terjadi kesalahan saat menyimpan; seluruh perubahan dibatalkan (rollback).']);
                $this->log($request, 'Import Gagal', $history, 'danger', 'Rollback transaksi: '.class_basename($e), category: 'import');
            }

            return response()->json(['message' => 'Import gagal disimpan. Seluruh perubahan dibatalkan; tidak ada data yang tersimpan.'], 500);
        }

        $history = $outcome['history']->fresh(['uploader', 'opd']);
        if (! $outcome['ok']) {
            $this->log($request, 'Import Gagal', $history, 'warning', $history->failure_reason, category: 'import');

            return response()->json([
                'message' => $history->failure_reason,
                'data' => $this->present($history, $outcome['result']),
            ], 422);
        }

        $this->log($request, 'Import Berhasil', $history, 'success', "{$history->imported_usulan} usulan ({$history->valid_rows} baris rincian) disimpan sebagai Draft", category: 'import');

        return response()->json(['data' => $this->present($history, $outcome['result'])]);
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $history = DB::transaction(function () use ($request, $id) {
            $history = ImportHistory::lockForUpdate()->findOrFail($id);
            $this->ensureUploader($history, $request->user());
            if ($history->status !== 'Pratinjau') {
                abort(response()->json(['message' => "Import berstatus {$history->status} tidak dapat dibatalkan."], 409));
            }
            $history->update(['status' => 'Dibatalkan']);

            return $history;
        });

        $this->log($request, 'Batalkan Import', $history, 'info', $history->file_name, category: 'import');

        return response()->json(['data' => $this->present($history->fresh(['uploader', 'opd']))]);
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'status' => 'nullable|string|max:20',
            'tahun' => 'nullable|string|size:4',
            'opd_id' => 'nullable|integer',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date',
            'search' => 'nullable|string|max:100',
        ]);

        $query = ImportHistory::with(['uploader:id,name', 'opd:id,kode,nama,singkatan']);
        if ($request->user()->role_id === 'OPERATOR') {
            $query->where('uploaded_by', $request->user()->id);
        }
        foreach (['status', 'tahun', 'opd_id'] as $field) {
            if ($value = $request->query($field)) {
                $query->where($field, $value);
            }
        }
        if ($from = $request->query('date_from')) {
            $query->whereDate('uploaded_at', '>=', $from);
        }
        if ($to = $request->query('date_to')) {
            $query->whereDate('uploaded_at', '<=', $to);
        }
        if ($search = trim((string) $request->query('search'))) {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
            $query->where(fn ($q) => $q->where('file_name', 'like', $like)
                ->orWhereHas('uploader', fn ($u) => $u->where('name', 'like', $like)));
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);

        return response()->json($query->latest('uploaded_at')->latest('id')->paginate($perPage));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $history = $this->visibleHistory($request, $id);

        return response()->json(['data' => [
            ...$this->present($history),
            'rows' => $history->rows()->get(['row_number', 'no_usulan', 'raw_data', 'status', 'errors', 'budget_entry_id'])
                ->map(fn (ImportRow $r) => [
                    'row_number' => $r->row_number,
                    'no_usulan' => $r->no_usulan,
                    'values' => $r->raw_data,
                    'status' => $r->status,
                    'errors' => $r->errors ?? [],
                    'budget_entry_id' => $r->budget_entry_id,
                ]),
        ]]);
    }

    public function errorReport(Request $request, int $id): StreamedResponse
    {
        $history = $this->visibleHistory($request, $id);
        $this->log($request, 'Unduh Laporan Kesalahan Import', $history, 'info', $history->file_name, category: 'import');

        $base = pathinfo($history->file_name, PATHINFO_FILENAME);

        return $this->download(BudgetImportWorkbook::errorReport($history), 'Laporan_Kesalahan_'.Str::slug($base, '_').'.xlsx');
    }

    // --------------------------------------------------------------- helpers

    /**
     * @param  array<string, mixed>  $result
     */
    protected function storeValidation(ImportHistory $history, array $result): void
    {
        $history->rows()->delete();
        $now = now();
        foreach (array_chunk($result['rows'], 500) as $chunk) {
            ImportRow::insert(array_map(fn (array $r) => [
                'import_history_id' => $history->id,
                'row_number' => $r['row_number'],
                'no_usulan' => $r['no_usulan'] !== null ? mb_substr((string) $r['no_usulan'], 0, 50) : null,
                'raw_data' => json_encode($r['values']),
                'status' => $r['status'],
                'errors' => $r['errors'] === [] ? null : json_encode($r['errors']),
                'created_at' => $now,
                'updated_at' => $now,
            ], $chunk));
        }

        $history->update([
            'tahun' => $result['tahun'],
            'opd_id' => $result['opd']?->id ?? $history->opd_id,
            'total_rows' => $result['summary']['total_rows'],
            'valid_rows' => $result['summary']['valid_rows'],
            'invalid_rows' => $result['summary']['invalid_rows'],
            'total_usulan' => $result['summary']['total_usulan'],
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $result
     * @return array<string, mixed>
     */
    protected function present(ImportHistory $history, ?array $result = null): array
    {
        $data = [
            'id' => $history->id,
            'file_name' => $history->file_name,
            'file_size' => $history->file_size,
            'status' => $history->status,
            'failure_reason' => $history->failure_reason,
            'tahun' => $history->tahun,
            'opd' => $history->opd?->only(['id', 'kode', 'nama', 'singkatan']),
            'uploader' => $history->uploader?->only(['id', 'name']),
            'uploaded_at' => $history->uploaded_at,
            'confirmed_at' => $history->confirmed_at,
            'total_rows' => $history->total_rows,
            'valid_rows' => $history->valid_rows,
            'invalid_rows' => $history->invalid_rows,
            'total_usulan' => $history->total_usulan,
            'imported_usulan' => $history->imported_usulan,
        ];

        if ($result !== null) {
            $data['can_import'] = $result['can_import'] && $history->status === 'Pratinjau';
            $data['summary'] = $result['summary'];
            $data['usulan'] = $result['usulan'];
            $data['rows'] = $result['rows'];
        }

        return $data;
    }

    protected function visibleHistory(Request $request, int $id): ImportHistory
    {
        $history = ImportHistory::with(['uploader:id,name', 'opd:id,kode,nama,singkatan'])->findOrFail($id);
        $user = $request->user();
        if ($user->role_id === 'OPERATOR' && (int) $history->uploaded_by !== (int) $user->id) {
            abort(response()->json(['message' => 'Data tidak ditemukan atau berada di luar kewenangan Anda.'], 404));
        }

        return $history;
    }

    protected function ensureUploader(ImportHistory $history, $user): void
    {
        if ((int) $history->uploaded_by !== (int) $user->id) {
            abort(response()->json(['message' => 'Hanya pengunggah berkas yang dapat memproses import ini.'], 403));
        }
    }

    protected function download($spreadsheet, string $fileName): StreamedResponse
    {
        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store',
        ]);
    }

    protected function log(Request $request, string $action, ?ImportHistory $history, string $severity, ?string $detail, string $category = 'import'): void
    {
        $user = $request->user();
        ActivityLog::create([
            'timestamp' => now(),
            'user_id' => $user->id,
            'user_name' => $user->name,
            'user_role' => $user->role_id,
            'action' => $action,
            'module' => 'Import Excel',
            'detail' => $detail,
            'severity' => $severity,
            'category' => $category,
            'record_id' => $history ? (string) $history->id : null,
            'record_label' => $history?->file_name,
            'target_route' => 'data-import-history',
            'new_values' => $history ? [
                'status' => $history->status,
                'total_rows' => $history->total_rows,
                'valid_rows' => $history->valid_rows,
                'invalid_rows' => $history->invalid_rows,
                'imported_usulan' => $history->imported_usulan,
            ] : null,
        ]);
    }
}
