<?php

namespace App\Http\Controllers\Api;

use App\Models\ActivityLog;
use App\Models\BudgetEntry;
use App\Models\BudgetEntryDetail;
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
use Illuminate\Http\Request;

/**
 * Budget-entry rules shared by manual input (BudgetEntryController) and the Excel
 * import (BudgetImportController), so both paths validate and store data identically.
 */
trait ManagesBudgetEntries
{
    /** Fields recorded in the audit snapshot (before/after). */
    protected const AUDITED_FIELDS = [
        'tahun', 'opd_id', 'prioritas_nasional_id', 'prioritas_provinsi_id', 'prioritas_kabupaten_id',
        'program_id', 'indikator_program_id', 'kegiatan_id', 'indikator_kegiatan_id',
        'subkegiatan_id', 'indikator_subkegiatan_id',
        'kua_ppas_program', 'kua_ppas_kegiatan', 'kua_ppas_subkegiatan',
        'rapbd_program', 'rapbd_kegiatan', 'rapbd_subkegiatan',
        'catatan_operator', 'sumber_dana', 'pelaksana_opd', 'status',
    ];

    /**
     * @param  array<int, array<string, mixed>>  $details
     */
    protected function syncDetails(BudgetEntry $entry, array $details): void
    {
        $entry->details()->delete();
        foreach ($details as $row) {
            $entry->details()->create($row);
        }
    }

    /**
     * Master-data consistency: every selection must exist, be active, belong to the
     * entry's fiscal year and follow its parent.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, array<int, string>>
     */
    protected function hierarchyIssues(array $data): array
    {
        $issues = [];
        $tahun = (string) ($data['tahun'] ?? '');
        $add = function (string $field, string $message) use (&$issues) {
            $issues[$field] ??= [];
            $issues[$field][] = $message;
        };

        if (! TahunAnggaran::where('tahun', $tahun)->where('status', 'Aktif')->exists()) {
            $add('tahun', 'Tahun anggaran tidak aktif atau tidak terdaftar.');
        }

        $opd = Opd::find($data['opd_id'] ?? null);
        if (! $opd || $opd->status !== 'Aktif') {
            $add('opd_id', 'SKPD tidak aktif atau tidak ditemukan.');
        }

        $active = function (?object $model, string $field, string $label) use ($add, $tahun): bool {
            if (! $model) {
                $add($field, "{$label} tidak ditemukan.");

                return false;
            }
            if (($model->status ?? 'Aktif') !== 'Aktif') {
                $add($field, "{$label} berstatus nonaktif.");
            }
            if ((string) $model->tahun !== $tahun) {
                $add($field, "{$label} bukan untuk tahun anggaran {$tahun}.");
            }

            return true;
        };

        $pn = PrioritasNasional::find($data['prioritas_nasional_id'] ?? null);
        $pp = PrioritasProvinsi::find($data['prioritas_provinsi_id'] ?? null);
        $pk = PrioritasKabupaten::find($data['prioritas_kabupaten_id'] ?? null);
        $active($pn, 'prioritas_nasional_id', 'Prioritas Nasional');
        if ($active($pp, 'prioritas_provinsi_id', 'Prioritas Provinsi') && $pn && $pp->prioritas_nasional_id !== null && (int) $pp->prioritas_nasional_id !== (int) $pn->id) {
            $add('prioritas_provinsi_id', 'Prioritas Provinsi tidak termasuk dalam Prioritas Nasional yang dipilih.');
        }
        if ($active($pk, 'prioritas_kabupaten_id', 'Prioritas Kabupaten') && $pp && $pk->prioritas_provinsi_id !== null && (int) $pk->prioritas_provinsi_id !== (int) $pp->id) {
            $add('prioritas_kabupaten_id', 'Prioritas Kabupaten tidak termasuk dalam Prioritas Provinsi yang dipilih.');
        }

        $program = Program::find($data['program_id'] ?? null);
        $kegiatan = Kegiatan::find($data['kegiatan_id'] ?? null);
        $sub = Subkegiatan::find($data['subkegiatan_id'] ?? null);
        if ($active($program, 'program_id', 'Program') && $opd && $program->opd_id !== null && (int) $program->opd_id !== (int) $opd->id) {
            $add('program_id', 'Program bukan kewenangan SKPD yang dipilih.');
        }
        if ($active($kegiatan, 'kegiatan_id', 'Kegiatan') && $program && (int) $kegiatan->program_id !== (int) $program->id) {
            $add('kegiatan_id', 'Kegiatan tidak termasuk dalam Program yang dipilih.');
        }
        if ($active($sub, 'subkegiatan_id', 'Subkegiatan') && $kegiatan && (int) $sub->kegiatan_id !== (int) $kegiatan->id) {
            $add('subkegiatan_id', 'Subkegiatan tidak termasuk dalam Kegiatan yang dipilih.');
        }

        foreach ([
            'indikator_program_id' => ['Program', $program, 'Indikator Program'],
            'indikator_kegiatan_id' => ['Kegiatan', $kegiatan, 'Indikator Kegiatan'],
            'indikator_subkegiatan_id' => ['Subkegiatan', $sub, 'Indikator Subkegiatan'],
        ] as $field => [$tingkat, $parent, $label]) {
            if (empty($data[$field])) {
                continue;
            }
            $indikator = Indikator::find($data[$field]);
            if (! $active($indikator, $field, $label)) {
                continue;
            }
            if ($indikator->tingkat !== $tingkat || ($parent && (int) $indikator->referensi_id !== (int) $parent->id)) {
                $add($field, "{$label} tidak sesuai dengan {$tingkat} yang dipilih.");
            }
        }

        return $issues;
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    protected function createEntry(array $validated, User $user): BudgetEntry
    {
        $nomorUrut = (int) BudgetEntry::withTrashed()
            ->where('tahun', $validated['tahun'])
            ->where('opd_id', $validated['opd_id'])
            ->lockForUpdate()
            ->max('nomor_urut') + 1;

        return BudgetEntry::create([
            ...$validated,
            'nomor_urut' => $nomorUrut,
            'status' => 'Draft',
            'created_by' => $user->id,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function snapshot(BudgetEntry $entry): array
    {
        $details = $entry->relationLoaded('details') ? $entry->details : $entry->details()->get();

        return [
            ...$entry->only(self::AUDITED_FIELDS),
            'details' => $details->map(fn (BudgetEntryDetail $d) => [
                'uraian' => $d->uraian,
                'volume' => (string) $d->volume,
                'satuan' => $d->satuan,
                'harga_satuan' => (int) $d->harga_satuan,
                'jumlah' => (int) $d->jumlah,
                'keterangan' => $d->keterangan,
            ])->values()->all(),
        ];
    }

    /**
     * Keeps only the fields that changed.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    protected function diff(array $before, array $after): array
    {
        $old = [];
        $new = [];
        foreach ($after as $key => $value) {
            if (($before[$key] ?? null) != $value) {
                $old[$key] = $before[$key] ?? null;
                $new[$key] = $value;
            }
        }

        return [$old, $new];
    }

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    protected function logActivity(
        Request $request,
        string $action,
        BudgetEntry $entry,
        string $severity,
        string $category,
        string $targetRoute,
        ?string $detail = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $notes = null,
    ): void {
        $user = $request->user();

        ActivityLog::create([
            'timestamp' => now(),
            'user_id' => $user->id,
            'user_name' => $user->name,
            'user_role' => $user->role_id,
            'action' => $action,
            'module' => 'Pengelolaan Data',
            'detail' => $detail ?? "Usulan #{$entry->nomor_urut} (ID {$entry->id}), status {$entry->status}",
            'severity' => $severity,
            'category' => $category,
            'record_id' => (string) $entry->id,
            'record_label' => "Usulan #{$entry->nomor_urut}",
            'target_route' => $targetRoute,
            'old_values' => $oldValues ?: null,
            'new_values' => $newValues ?: null,
            'notes' => $notes ?? ($newValues['catatan_operator'] ?? null),
        ]);
    }
}
