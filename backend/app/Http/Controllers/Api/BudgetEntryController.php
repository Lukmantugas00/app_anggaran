<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\BudgetEntry;
use App\Models\BudgetEntryDetail;
use App\Models\Indikator;
use App\Models\Kegiatan;
use App\Models\Notification;
use App\Models\Opd;
use App\Models\Program;
use App\Models\Setting;
use App\Models\Subkegiatan;
use App\Models\SubmissionPeriod;
use App\Models\TahunAnggaran;
use App\Models\User;
use App\Models\VerificationHistory;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Input & pengajuan anggaran (FASE 4).
 *
 * Aturan yang ditegakkan server:
 * - Operator hanya melihat entri SKPD-nya; hanya pembuat draft yang boleh mengubah,
 *   menghapus, atau mengajukan.
 * - Pilihan master harus konsisten dengan relasinya (PN→PP→PK, SKPD→Program→Kegiatan→Subkegiatan,
 *   indikator sesuai tingkat & referensi), aktif, dan pada tahun anggaran yang sama.
 * - Rincian: jumlah = volume × harga satuan (dihitung server); total rincian menjadi
 *   pagu RAPBD Perubahan Subkegiatan; nilai dari klien diabaikan.
 * - Transisi status: Draft/Dikembalikan → Diajukan (pengajuan), Diajukan → Disetujui/Dikembalikan
 *   (verifikasi). Data Diajukan/Disetujui tidak dapat diubah atau dihapus.
 * - Pengajuan hanya dalam periode berstatus Dibuka dan tanggal hari ini (WIB) dalam rentangnya.
 */
class BudgetEntryController extends Controller
{
    use ManagesBudgetEntries;

    /** @var array<int, string> */
    protected const EDITABLE_STATUSES = ['Draft', 'Dikembalikan'];

    protected const PERIOD_TIMEZONE = 'Asia/Jakarta';

    public function index(Request $request): JsonResponse
    {
        $query = $this->scopedQuery($request)
            ->with(['opd', 'program', 'kegiatan', 'subkegiatan', 'createdBy', 'verifiedBy', 'reviewStartedBy:id,name']);

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($tahun = $request->query('tahun')) {
            $query->where('tahun', $tahun);
        }

        if ($opdId = $request->query('opd_id')) {
            $query->where('opd_id', $opdId);
        }

        if ($pnId = $request->query('prioritas_nasional_id')) {
            $query->where('prioritas_nasional_id', $pnId);
        }

        // e.g. exclude_status=Draft for the "Pengajuan" verification view
        if ($excluded = $request->query('exclude_status')) {
            $query->where('status', '!=', $excluded);
        }

        if ($search = trim((string) $request->query('search'))) {
            $this->applySearch($query, $search);
        }

        // Tanggal pengajuan (submitted_at), inclusive, format YYYY-MM-DD.
        if ($from = $request->query('submitted_from')) {
            $query->whereDate('submitted_at', '>=', $from);
        }
        if ($to = $request->query('submitted_to')) {
            $query->whereDate('submitted_at', '<=', $to);
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);

        return response()->json($query->latest('id')->paginate($perPage));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $entry = $this->scopedQuery($request)->with([
            'opd', 'program', 'kegiatan', 'subkegiatan', 'details',
            'createdBy', 'verifiedBy', 'reviewStartedBy:id,name', 'prioritasNasional',
            'prioritasProvinsi', 'prioritasKabupaten', 'verificationHistories',
        ])->findOrFail($id);

        return response()->json(['data' => $entry]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $entry = DB::transaction(function () use ($request, $user) {
            // Validated inside the transaction so typed Bagian B names are rolled back on failure.
            [$attributes, $details] = $this->validateEntry($request, $user);
            $entry = $this->createEntry([...$attributes, 'rapbd_subkegiatan' => $this->detailsTotal($details)], $user);
            $this->syncDetails($entry, $details ?? []);

            return $entry;
        });

        $this->logActivity(
            $request, 'Buat Data Anggaran', $entry, 'info', 'modifikasi', 'data-draft',
            newValues: $this->snapshot($entry),
        );

        return response()->json(['data' => $this->withRelations($entry)], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        [$entry, $before] = DB::transaction(function () use ($request, $user, $id) {
            $entry = $this->scopedQuery($request)->lockForUpdate()->findOrFail($id);
            $this->ensureOwner($entry, $user, 'mengubah');

            if (! in_array($entry->status, self::EDITABLE_STATUSES, true)) {
                abort(response()->json([
                    'message' => "Data berstatus {$entry->status} tidak dapat diubah. Perubahan setelah diajukan/disetujui harus melalui mekanisme revisi.",
                ], 422));
            }

            [$attributes, $details] = $this->validateEntry($request, $user);
            $before = $this->snapshot($entry);

            if ($details !== null) {
                $attributes['rapbd_subkegiatan'] = $this->detailsTotal($details);
                $this->syncDetails($entry, $details);
            }

            $entry->update($attributes);

            return [$entry->fresh(), $before];
        });

        [$old, $new] = $this->diff($before, $this->snapshot($entry));
        $this->logActivity(
            $request, 'Ubah Data Anggaran', $entry, 'info', 'modifikasi', 'data-list',
            oldValues: $old, newValues: $new,
        );

        return response()->json(['data' => $this->withRelations($entry)]);
    }

    /**
     * Read-only completeness check shown to the operator before submitting.
     */
    public function submissionCheck(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $entry = $this->scopedQuery($request)->with('details')->findOrFail($id);

        $issues = $this->submissionIssues($entry, $user);
        if ($user->role_id === 'OPERATOR' && (int) $entry->created_by !== (int) $user->id) {
            $issues['created_by'] = ['Hanya pembuat draft yang dapat mengajukan data ini.'];
        }

        $period = $this->openPeriod();

        return response()->json([
            'data' => [
                'can_submit' => $issues === [],
                'issues' => $issues,
                'period' => $period?->only(['id', 'tahap', 'mulai', 'selesai', 'status']),
            ],
        ]);
    }

    public function submit(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        [$entry, $previous] = DB::transaction(function () use ($request, $user, $id) {
            // Row lock: two concurrent submissions of the same entry are serialised; the
            // second one sees status "Diajukan" and is rejected (no double submission).
            $entry = $this->scopedQuery($request)->with('details')->lockForUpdate()->findOrFail($id);
            $this->ensureOwner($entry, $user, 'mengajukan');

            if ($entry->status === 'Diajukan') {
                abort(response()->json(['message' => 'Data ini sudah diajukan dan sedang menunggu verifikasi.'], 409));
            }

            $issues = $this->submissionIssues($entry, $user);
            if ($issues !== []) {
                throw ValidationException::withMessages($issues);
            }

            $previous = $entry->status;
            $entry->update([
                'status' => config('rapbd.verification_required') ? 'Diajukan' : 'Disetujui',
                'submitted_at' => now(),
                'review_started_by' => null,
                'review_started_at' => null,
            ]);

            return [$entry, $previous];
        });

        if (config('rapbd.verification_required')) {
            $this->notifyVerifiers($user, $entry);
            $this->logActivity(
                $request,
                $previous === 'Dikembalikan' ? 'Ajukan Ulang Pengajuan' : 'Ajukan Pengajuan',
                $entry, 'success', 'verifikasi', 'verif-menunggu',
                oldValues: ['status' => $previous], newValues: ['status' => 'Diajukan'],
            );
        } else {
            $this->logActivity(
                $request, 'Simpan Final', $entry, 'success', 'input', 'data-list',
                oldValues: ['status' => $previous], newValues: ['status' => 'Disetujui'],
            );
        }

        return response()->json(['data' => $this->withRelations($entry->fresh())]);
    }

    /**
     * Verifier opens a submission for review: the operator is notified once that the
     * submission was received for checking. No new status is introduced.
     */
    public function startReview(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        [$entry, $started] = DB::transaction(function () use ($id, $user) {
            $entry = BudgetEntry::lockForUpdate()->findOrFail($id);
            if ($entry->status !== 'Diajukan') {
                abort(response()->json(['message' => "Pengajuan berstatus {$entry->status} tidak sedang menunggu verifikasi."], 422));
            }
            if ($entry->review_started_at !== null) {
                return [$entry, false];
            }
            $entry->update(['review_started_by' => $user->id, 'review_started_at' => now()]);

            return [$entry, true];
        });

        if ($started) {
            Notification::create([
                'user_id' => $entry->created_by,
                'title' => 'Pengajuan sedang diperiksa',
                'message' => "Usulan #{$entry->nomor_urut} diterima dan sedang diperiksa oleh ".rtrim($user->name, '.').'.',
                'timestamp' => now(),
                'target_route' => 'verif-pengajuan',
                'record_id' => (string) $entry->id,
                'record_number' => $entry->nomor_urut,
                'status_change' => 'Diajukan',
                'actor_name' => $user->name,
                'type' => 'info',
            ]);
            $this->logActivity($request, 'Mulai Pemeriksaan', $entry, 'info', 'verifikasi', 'verif-menunggu');
        }

        return response()->json(['data' => $this->withRelations($entry->fresh(['reviewStartedBy:id,name']))->load('reviewStartedBy:id,name')]);
    }

    /**
     * Verifier checklist: master relations, rincian vs pagu, nominal and completeness.
     * Integrity problems (`blocking`) prevent approval; the auto-check is advisory.
     */
    public function verificationCheck(Request $request, int $id): JsonResponse
    {
        $entry = BudgetEntry::with('details')->findOrFail($id);

        return response()->json(['data' => [
            'blocking' => $this->integrityIssues($entry),
            'auto_check' => $entry->autoCheck(),
            'rincian' => [
                'jumlah_baris' => $entry->details->count(),
                'total' => (int) $entry->details->sum('jumlah'),
                'pagu_rapbd_subkegiatan' => $entry->rapbd_subkegiatan === null ? null : (int) $entry->rapbd_subkegiatan,
            ],
        ]]);
    }

    public function verify(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'decision' => 'required|in:Disetujui,Dikembalikan',
            'notes' => 'nullable|required_if:decision,Dikembalikan|string|min:5|max:2000',
        ], [
            'notes.required_if' => 'Catatan/alasan pengembalian wajib diisi.',
            'notes.min' => 'Catatan verifikator minimal 5 karakter.',
        ], ['notes' => 'Catatan verifikator']);
        $notes = trim((string) ($validated['notes'] ?? '')) ?: 'Disetujui tanpa catatan tambahan.';
        $user = $request->user();

        $entry = DB::transaction(function () use ($id, $validated, $notes, $user) {
            // Row lock + status check: two concurrent decisions cannot both succeed.
            $entry = BudgetEntry::with('details')->lockForUpdate()->findOrFail($id);

            if (in_array($entry->status, ['Disetujui', 'Dikembalikan'], true) && $entry->verified_at !== null) {
                $by = User::find($entry->verified_by)?->name ?? 'verifikator lain';
                abort(response()->json([
                    // rtrim avoids "M.M.." when the name ends with an academic title.
                    'message' => "Pengajuan ini sudah diputus ({$entry->status}) oleh ".rtrim($by, '.').'.',
                ], 409));
            }
            if ($entry->status !== 'Diajukan') {
                abort(response()->json(['message' => 'Hanya pengajuan berstatus Diajukan yang dapat diverifikasi.'], 422));
            }

            if ($validated['decision'] === 'Disetujui' && ($issues = $this->integrityIssues($entry)) !== []) {
                throw ValidationException::withMessages($issues);
            }

            $entry->update([
                'status' => $validated['decision'],
                'verified_by' => $user->id,
                'verified_at' => now(),
                'catatan_verifikator' => $notes,
            ]);

            VerificationHistory::create([
                'budget_entry_id' => $entry->id,
                'verifier_id' => $user->id,
                'decision' => $validated['decision'],
                'notes' => $notes,
            ]);

            return $entry;
        });

        Notification::create([
            'user_id' => $entry->created_by,
            'title' => $validated['decision'] === 'Disetujui' ? 'Pengajuan disetujui' : 'Pengajuan dikembalikan',
            'message' => "Usulan #{$entry->nomor_urut} telah {$validated['decision']} oleh {$user->name}: {$notes}",
            'timestamp' => now(),
            'target_route' => $validated['decision'] === 'Disetujui' ? 'verif-disetujui' : 'verif-dikembalikan',
            'record_id' => (string) $entry->id,
            'record_number' => $entry->nomor_urut,
            'status_change' => $validated['decision'],
            'actor_name' => $user->name,
            'type' => $validated['decision'] === 'Disetujui' ? 'success' : 'danger',
        ]);

        $this->logActivity(
            $request,
            $validated['decision'] === 'Disetujui' ? 'Setujui Verifikasi' : 'Kembalikan Data',
            $entry,
            $validated['decision'] === 'Disetujui' ? 'success' : 'warning',
            'verifikasi',
            $validated['decision'] === 'Disetujui' ? 'verif-disetujui' : 'verif-dikembalikan',
            oldValues: ['status' => 'Diajukan'],
            newValues: ['status' => $validated['decision'], 'verified_by' => $user->id, 'verified_at' => $entry->verified_at?->toIso8601String()],
            notes: $notes,
        );

        return response()->json(['data' => $this->withRelations($entry->fresh())]);
    }

    /**
     * Data-integrity problems that block approval: master relations no longer valid,
     * missing rincian, or a Subkegiatan RAPBD that differs from the rincian total.
     *
     * @return array<string, array<int, string>>
     */
    protected function integrityIssues(BudgetEntry $entry): array
    {
        $issues = $this->hierarchyIssues($entry->only(self::AUDITED_FIELDS));
        $details = $entry->relationLoaded('details') ? $entry->details : $entry->details()->get();

        if ($details->isEmpty()) {
            $issues['details'][] = 'Pengajuan tidak memiliki rincian anggaran.';
        } elseif ((int) $details->sum('jumlah') !== (int) $entry->rapbd_subkegiatan) {
            $issues['rapbd_subkegiatan'][] = 'Pagu RAPBD Subkegiatan tidak sama dengan total rincian.';
        }
        foreach (['rapbd_program' => 'Program', 'rapbd_kegiatan' => 'Kegiatan'] as $field => $label) {
            if ($entry->{$field} === null) {
                $issues[$field][] = "Pagu RAPBD/RKA Perubahan {$label} belum diisi.";
            }
        }

        return $issues;
    }

    public function verificationHistories(int $id): JsonResponse
    {
        $histories = VerificationHistory::with('verifier')
            ->where('budget_entry_id', $id)
            ->latest()
            ->get();

        return response()->json(['data' => $histories]);
    }

    /**
     * Change history of one entry (audit log rows), visible to anyone who may see the entry.
     */
    public function history(Request $request, int $id): JsonResponse
    {
        $entry = $this->scopedQuery($request)->withTrashed()->findOrFail($id);

        $logs = ActivityLog::query()
            ->where('module', 'Pengelolaan Data')
            ->where('record_id', (string) $entry->id)
            ->orderBy('timestamp')
            ->orderBy('id')
            ->get(['id', 'timestamp', 'user_name', 'user_role', 'action', 'detail', 'severity', 'old_values', 'new_values', 'notes']);

        return response()->json(['data' => $logs]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        [$entry, $snapshot] = DB::transaction(function () use ($request, $user, $id) {
            $entry = $this->scopedQuery($request)->with('details')->lockForUpdate()->findOrFail($id);
            $this->ensureOwner($entry, $user, 'menghapus');

            if ($entry->status !== 'Draft') {
                abort(response()->json(['message' => 'Hanya draft yang dapat dihapus.'], 422));
            }

            $snapshot = $this->snapshot($entry);
            $entry->delete();

            return [$entry, $snapshot];
        });

        $this->logActivity(
            $request, 'Hapus Draft', $entry, 'warning', 'modifikasi', 'data-draft',
            oldValues: $snapshot,
        );

        return response()->json(['message' => 'Draft berhasil dihapus.']);
    }

    // ------------------------------------------------------------------ rules

    /**
     * Validates an input-form payload. Returns the entry attributes and the normalised
     * rincian rows (null when the payload has no `details` key).
     *
     * @return array{0: array<string, mixed>, 1: array<int, array<string, mixed>>|null}
     */
    protected function validateEntry(Request $request, User $user): array
    {
        $rules = [
            ...$this->storeRules($user),
            'details' => ['sometimes', 'array', 'max:200'],
            'details.*.uraian' => ['required', 'string', 'max:500'],
            'details.*.volume' => ['required', 'regex:/^\d{1,13}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'details.*.satuan' => ['required', 'string', 'max:50'],
            'details.*.harga_satuan' => ['required', 'integer', 'min:0', 'max:'.BudgetEntryDetail::MAX_RUPIAH],
            'details.*.keterangan' => ['nullable', 'string', 'max:1000'],
        ];

        $this->resolveTypedHierarchy($request, $user);

        $validated = Validator::make($request->all(), $rules, $this->validationMessages(), $this->validationAttributes())->validate();

        $details = null;
        if (array_key_exists('details', $validated)) {
            $details = $this->normaliseDetails($validated['details']);
        }
        unset($validated['details']);

        $issues = $this->hierarchyIssues($validated);
        if ($issues !== []) {
            throw ValidationException::withMessages($issues);
        }

        return [$validated, $details];
    }

    /**
     * Bagian B is typed freely by the SKPD. Each name is matched (ignoring case and extra
     * spaces) under its parent, or stored as a new master record with an automatic code,
     * then replaced by its id so the usual hierarchy rules and recaps apply.
     * Must run inside a database transaction.
     */
    protected function resolveTypedHierarchy(Request $request, User $user): void
    {
        $names = $request->validate([
            'program_nama' => 'sometimes|nullable|string|max:255',
            'kegiatan_nama' => 'sometimes|nullable|string|max:255',
            'subkegiatan_nama' => 'sometimes|nullable|string|max:255',
            'indikator_program_nama' => 'sometimes|nullable|string|max:255',
            'indikator_kegiatan_nama' => 'sometimes|nullable|string|max:255',
            'indikator_subkegiatan_nama' => 'sometimes|nullable|string|max:255',
        ]);

        $opdId = (int) $request->input('opd_id');
        $tahun = (string) $request->input('tahun');

        // Invalid context creates nothing; the regular validation reports it.
        if ($names === []
            || ($user->role_id === 'OPERATOR' && (int) $user->opd_id !== $opdId)
            || ! Opd::whereKey($opdId)->where('status', 'Aktif')->exists()
            || ! TahunAnggaran::where('tahun', $tahun)->where('status', 'Aktif')->exists()) {
            return;
        }

        $program = $this->typedMaster(Program::class, 'PRG', $names['program_nama'] ?? null, $tahun,
            ['status' => 'Aktif', 'opd_id' => $opdId],
            fn ($query) => $query->where(fn ($q) => $q->where('opd_id', $opdId)->orWhereNull('opd_id')));
        $kegiatan = $program ? $this->typedMaster(Kegiatan::class, 'KGT', $names['kegiatan_nama'] ?? null, $tahun,
            ['status' => 'Aktif', 'program_id' => $program->id],
            fn ($query) => $query->where('program_id', $program->id)) : null;
        $subkegiatan = $kegiatan ? $this->typedMaster(Subkegiatan::class, 'SUB', $names['subkegiatan_nama'] ?? null, $tahun,
            ['status' => 'Aktif', 'kegiatan_id' => $kegiatan->id],
            fn ($query) => $query->where('kegiatan_id', $kegiatan->id)) : null;

        $merge = ['program_id' => $program?->id, 'kegiatan_id' => $kegiatan?->id, 'subkegiatan_id' => $subkegiatan?->id];

        foreach (['program' => ['Program', $program], 'kegiatan' => ['Kegiatan', $kegiatan], 'subkegiatan' => ['Subkegiatan', $subkegiatan]] as $key => [$tingkat, $parent]) {
            $indikator = $parent ? $this->typedMaster(Indikator::class, 'IND', $names["indikator_{$key}_nama"] ?? null, $tahun,
                ['tingkat' => $tingkat, 'referensi_id' => $parent->id],
                fn ($query) => $query->where('tingkat', $tingkat)->where('referensi_id', $parent->id)) : null;
            $merge["indikator_{$key}_id"] = $indikator?->id;
        }

        $request->merge($merge);
    }

    /**
     * @param  class-string<Model>  $model
     * @param  array<string, mixed>  $attributes
     */
    private function typedMaster(string $model, string $prefix, ?string $name, string $tahun, array $attributes, Closure $scope): ?Model
    {
        $name = Str::squish((string) $name);
        if ($name === '') {
            return null;
        }

        $existing = $model::query()->where('tahun', $tahun)->tap($scope)
            ->whereRaw('lower(nama) = ?', [Str::lower($name)])->first();
        if ($existing) {
            return $existing;
        }

        $last = $model::withTrashed()->where('tahun', $tahun)->where('kode', 'like', "{$prefix}-%")->pluck('kode')
            ->map(fn (string $kode): int => (int) substr($kode, strlen($prefix) + 1))
            ->max() ?? 0;

        return $model::create([...$attributes, 'kode' => sprintf('%s-%04d', $prefix, $last + 1), 'nama' => $name, 'tahun' => $tahun]);
    }

    /**
     * Server-side amounts: jumlah = volume × harga_satuan; the client's jumlah is ignored.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    protected function normaliseDetails(array $rows): array
    {
        $normalised = [];
        $total = '0';
        $errors = [];

        foreach (array_values($rows) as $index => $row) {
            $volume = (string) $row['volume'];
            $jumlah = BudgetEntryDetail::calculateJumlah($volume, (int) $row['harga_satuan']);

            if (bccomp($jumlah, (string) BudgetEntryDetail::MAX_RUPIAH) > 0) {
                $errors["details.{$index}.harga_satuan"] = ['Jumlah baris rincian melebihi batas Rp 999 triliun.'];
            }

            $total = bcadd($total, $jumlah);
            $normalised[] = [
                'urutan' => $index + 1,
                'uraian' => trim($row['uraian']),
                'volume' => $volume,
                'satuan' => trim($row['satuan']),
                'harga_satuan' => (int) $row['harga_satuan'],
                'jumlah' => (int) $jumlah,
                'keterangan' => isset($row['keterangan']) && trim((string) $row['keterangan']) !== '' ? trim($row['keterangan']) : null,
            ];
        }

        if (bccomp($total, (string) BudgetEntryDetail::MAX_RUPIAH) > 0) {
            $errors['details'] = ['Total rincian melebihi batas Rp 999 triliun.'];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $normalised;
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $details
     */
    protected function detailsTotal(?array $details): ?int
    {
        if ($details === null || $details === []) {
            return null;
        }

        return (int) array_sum(array_column($details, 'jumlah'));
    }

    /**
     * Everything that must hold before an entry may be submitted.
     *
     * @return array<string, array<int, string>>
     */
    protected function submissionIssues(BudgetEntry $entry, User $user): array
    {
        $issues = [];
        $add = function (string $field, string $message) use (&$issues) {
            $issues[$field] ??= [];
            $issues[$field][] = $message;
        };

        if (! in_array($entry->status, self::EDITABLE_STATUSES, true)) {
            $add('status', "Data berstatus {$entry->status} tidak dapat diajukan.");
        }

        foreach ([
            'indikator_program_id' => 'Indikator Program',
            'indikator_kegiatan_id' => 'Indikator Kegiatan',
            'indikator_subkegiatan_id' => 'Indikator Subkegiatan',
        ] as $field => $label) {
            if (empty($entry->{$field})) {
                $add($field, "{$label} wajib dipilih sebelum pengajuan.");
            }
        }

        foreach (['rapbd_program' => 'Program', 'rapbd_kegiatan' => 'Kegiatan'] as $field => $label) {
            if ($entry->{$field} === null) {
                $add($field, "Pagu RAPBD/RKA Perubahan {$label} wajib diisi sebelum pengajuan.");
            }
        }

        $details = $entry->relationLoaded('details') ? $entry->details : $entry->details()->get();
        if ($details->isEmpty()) {
            $add('details', 'Rincian anggaran minimal satu baris sebelum pengajuan.');
        } elseif ((int) $details->sum('jumlah') !== (int) $entry->rapbd_subkegiatan) {
            $add('rapbd_subkegiatan', 'Pagu RAPBD Subkegiatan tidak sama dengan total rincian. Simpan ulang data.');
        }

        foreach ($this->hierarchyIssues($entry->only(self::AUDITED_FIELDS)) as $field => $messages) {
            foreach ($messages as $message) {
                $add($field, $message);
            }
        }

        if ($user->role_id === 'OPERATOR' && (int) $entry->opd_id !== (int) $user->opd_id) {
            $add('opd_id', 'SKPD data tidak sesuai dengan penugasan akun Anda.');
        }

        if ($this->changeNoteRequired($entry) && trim((string) $entry->catatan_operator) === '') {
            $add('catatan_operator', 'Perubahan pagu Subkegiatan melebihi 50%, alasan teknis wajib diisi.');
        }

        if (! $this->openPeriod()) {
            $add('periode', 'Periode pengajuan sedang ditutup. Pengajuan hanya dapat dilakukan pada periode berstatus Dibuka dan dalam rentang tanggalnya.');
        }

        return $issues;
    }

    /**
     * Same rule as the input form: when the setting is on, a Subkegiatan change above 50%
     * (or any value when KUA PPAS is 0) needs an operator note.
     *
     * NOTE: sementara dinonaktifkan (catatan opsional). Kembalikan logika di bawah bila diperlukan.
     */
    protected function changeNoteRequired(BudgetEntry $entry): bool
    {
        return false;

        // --- original rule (disabled) ---
        // $setting = Setting::find('require_change_note_on_diff');
        // if ($setting && $setting->value === false) {
        //     return false;
        // }
        // if ($entry->rapbd_subkegiatan === null) {
        //     return false;
        // }
        //
        // $kua = (int) $entry->kua_ppas_subkegiatan;
        // $rapbd = (int) $entry->rapbd_subkegiatan;
        // $pct = $kua === 0 ? ($rapbd > 0 ? 100 : 0) : abs(($rapbd - $kua) / $kua * 100);
        //
        // return $pct > 50;
    }

    protected function openPeriod(): ?SubmissionPeriod
    {
        $today = now(self::PERIOD_TIMEZONE)->toDateString();

        return SubmissionPeriod::where('status', 'Dibuka')
            ->whereDate('mulai', '<=', $today)
            ->whereDate('selesai', '>=', $today)
            ->orderBy('mulai')
            ->first();
    }

    /**
     * Only the operator who created an entry may change, delete or submit it.
     */
    protected function ensureOwner(BudgetEntry $entry, User $user, string $action): void
    {
        if ((int) $entry->created_by !== (int) $user->id) {
            abort(response()->json([
                'message' => "Hanya pembuat draft yang dapat {$action} data ini.",
            ], 403));
        }
    }

    /**
     * Free-text search over the same fields the list page searched before:
     * SKPD, priorities, program/kegiatan/subkegiatan (kode & nama), pelaksana,
     * sumber dana, status, creator name and the usulan number.
     */
    protected function applySearch(Builder $query, string $search): void
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
        $codeOrName = fn (Builder $q) => $q->where('kode', 'like', $like)->orWhere('nama', 'like', $like);

        $query->where(function (Builder $q) use ($like, $search, $codeOrName) {
            $q->where('pelaksana_opd', 'like', $like)
                ->orWhere('sumber_dana', 'like', $like)
                ->orWhere('status', 'like', $like)
                ->orWhereHas('opd', fn (Builder $o) => $o->where('nama', 'like', $like)
                    ->orWhere('singkatan', 'like', $like)
                    ->orWhere('kode', 'like', $like))
                ->orWhereHas('prioritasNasional', $codeOrName)
                ->orWhereHas('prioritasProvinsi', $codeOrName)
                ->orWhereHas('prioritasKabupaten', $codeOrName)
                ->orWhereHas('program', $codeOrName)
                ->orWhereHas('kegiatan', $codeOrName)
                ->orWhereHas('subkegiatan', $codeOrName)
                ->orWhereHas('createdBy', fn (Builder $u) => $u->where('name', 'like', $like));

            if (ctype_digit(ltrim($search, '#'))) {
                $q->orWhere('nomor_urut', (int) ltrim($search, '#'));
            }
        });
    }

    /**
     * Entries visible to the current user. Operators only see their own SKPD;
     * an operator without an SKPD sees nothing.
     */
    protected function scopedQuery(Request $request): Builder
    {
        $user = $request->user();
        $query = BudgetEntry::query();

        if ($user->role_id === 'OPERATOR') {
            if ($user->opd_id) {
                $query->where('opd_id', $user->opd_id);
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        return $query;
    }

    protected function withRelations(BudgetEntry $entry): BudgetEntry
    {
        return $entry->load(['opd', 'program', 'kegiatan', 'subkegiatan', 'details', 'createdBy', 'verifiedBy', 'reviewStartedBy:id,name']);
    }

    protected function notifyVerifiers(User $actor, BudgetEntry $entry): void
    {
        $verifierIds = User::where('role_id', 'VERIFIKATOR')->where('status', 'Aktif')->pluck('id');

        foreach ($verifierIds as $verifierId) {
            Notification::create([
                'user_id' => $verifierId,
                'title' => 'Pengajuan menunggu verifikasi',
                'message' => "Usulan #{$entry->nomor_urut} diajukan oleh {$actor->name} untuk verifikasi.",
                'timestamp' => now(),
                'target_route' => 'verif-menunggu',
                'record_id' => (string) $entry->id,
                'record_number' => $entry->nomor_urut,
                'status_change' => 'Diajukan',
                'actor_name' => $actor->name,
                'type' => 'info',
            ]);
        }
    }

    /**
     * Validation rules for operator-entered data. Operators may only use their
     * own SKPD; verifier notes are written by the verify endpoint only. The
     * Subkegiatan RAPBD value comes from the rincian, except for the Excel import.
     *
     * @return array<string, mixed>
     */
    protected function storeRules(User $user, bool $allowManualSubkegiatan = false): array
    {
        $opdRule = ['required', 'exists:opds,id'];
        if ($user->role_id === 'OPERATOR') {
            $opdRule[] = Rule::in([$user->opd_id]);
        }
        $rupiah = 'integer|min:0|max:'.BudgetEntryDetail::MAX_RUPIAH;

        $rules = [
            'tahun' => 'required|string|size:4',
            'opd_id' => $opdRule,
            'prioritas_nasional_id' => 'required|exists:prioritas_nasional,id',
            'prioritas_provinsi_id' => 'required|exists:prioritas_provinsi,id',
            'prioritas_kabupaten_id' => 'required|exists:prioritas_kabupaten,id',
            'program_id' => 'required|exists:programs,id',
            'kegiatan_id' => 'required|exists:kegiatans,id',
            'subkegiatan_id' => 'required|exists:subkegiatans,id',
            'indikator_program_id' => 'nullable|exists:indikators,id',
            'indikator_kegiatan_id' => 'nullable|exists:indikators,id',
            'indikator_subkegiatan_id' => 'nullable|exists:indikators,id',
            'kua_ppas_program' => 'required|'.$rupiah,
            'kua_ppas_kegiatan' => 'required|'.$rupiah,
            'kua_ppas_subkegiatan' => 'required|'.$rupiah,
            'rapbd_program' => 'nullable|'.$rupiah,
            'rapbd_kegiatan' => 'nullable|'.$rupiah,
            'catatan_operator' => 'nullable|string|max:5000',
            'sumber_dana' => 'nullable|string|max:255',
            'pelaksana_opd' => 'nullable|string|max:255',
        ];

        if ($allowManualSubkegiatan) {
            $rules['rapbd_subkegiatan'] = 'nullable|'.$rupiah;
        }

        return $rules;
    }

    /**
     * Indonesian validation messages shown directly in the input form.
     *
     * @return array<string, string>
     */
    protected function validationMessages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'integer' => ':attribute harus berupa angka bulat (Rupiah tanpa desimal).',
            'min' => ':attribute tidak boleh bernilai negatif.',
            'exists' => ':attribute tidak ditemukan di master data.',
            'max' => ':attribute melebihi batas yang diizinkan.',
            'opd_id.in' => 'SKPD harus sesuai penugasan akun Anda.',
            'details.*.volume.regex' => 'Volume harus angka positif dengan maksimal 2 angka desimal.',
            'details.*.volume.not_regex' => 'Volume harus lebih besar dari 0.',
            'details.max' => 'Rincian anggaran maksimal 200 baris.',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'tahun' => 'Tahun anggaran',
            'opd_id' => 'SKPD pengusul',
            'prioritas_nasional_id' => 'Prioritas Nasional',
            'prioritas_provinsi_id' => 'Prioritas Provinsi',
            'prioritas_kabupaten_id' => 'Prioritas Kabupaten',
            'program_id' => 'Program',
            'kegiatan_id' => 'Kegiatan',
            'subkegiatan_id' => 'Subkegiatan',
            'indikator_program_id' => 'Indikator Program',
            'indikator_kegiatan_id' => 'Indikator Kegiatan',
            'indikator_subkegiatan_id' => 'Indikator Subkegiatan',
            'kua_ppas_program' => 'Pagu KUA PPAS Program',
            'kua_ppas_kegiatan' => 'Pagu KUA PPAS Kegiatan',
            'kua_ppas_subkegiatan' => 'Pagu KUA PPAS Subkegiatan',
            'rapbd_program' => 'Pagu RAPBD Perubahan Program',
            'rapbd_kegiatan' => 'Pagu RAPBD Perubahan Kegiatan',
            'rapbd_subkegiatan' => 'Pagu RAPBD Perubahan Subkegiatan',
            'catatan_operator' => 'Catatan operator',
            'sumber_dana' => 'Sumber dana',
            'pelaksana_opd' => 'Pelaksana SKPD',
            'details' => 'Rincian anggaran',
            'details.*.uraian' => 'Uraian rincian',
            'details.*.volume' => 'Volume',
            'details.*.satuan' => 'Satuan',
            'details.*.harga_satuan' => 'Harga satuan',
            'details.*.keterangan' => 'Keterangan rincian',
        ];
    }
}
