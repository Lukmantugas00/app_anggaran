<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[HasFactory]
class BudgetEntry extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'nomor_urut',
        'tahun',
        'opd_id',
        'prioritas_nasional_id',
        'prioritas_provinsi_id',
        'prioritas_kabupaten_id',
        'program_id',
        'indikator_program_id',
        'kegiatan_id',
        'indikator_kegiatan_id',
        'subkegiatan_id',
        'indikator_subkegiatan_id',
        'kua_ppas_program',
        'kua_ppas_kegiatan',
        'kua_ppas_subkegiatan',
        'rapbd_program',
        'rapbd_kegiatan',
        'rapbd_subkegiatan',
        'catatan_operator',
        'catatan_verifikator',
        'sumber_dana',
        'pelaksana_opd',
        'status',
        'created_by',
        'verified_by',
        'verified_at',
        'submitted_at',
        'review_started_by',
        'review_started_at',
    ];

    protected $casts = [
        'verified_at' => 'datetime',
        'submitted_at' => 'datetime',
        'review_started_at' => 'datetime',
    ];

    public function opd()
    {
        return $this->belongsTo(Opd::class, 'opd_id', 'id');
    }

    public function program()
    {
        return $this->belongsTo(Program::class, 'program_id', 'id');
    }

    public function kegiatan()
    {
        return $this->belongsTo(Kegiatan::class, 'kegiatan_id', 'id');
    }

    public function subkegiatan()
    {
        return $this->belongsTo(Subkegiatan::class, 'subkegiatan_id', 'id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }

    public function verifiedBy()
    {
        return $this->belongsTo(User::class, 'verified_by', 'id');
    }

    public function reviewStartedBy()
    {
        return $this->belongsTo(User::class, 'review_started_by', 'id');
    }

    public function details()
    {
        return $this->hasMany(BudgetEntryDetail::class)->orderBy('urutan');
    }

    public function verificationHistories()
    {
        return $this->hasMany(VerificationHistory::class, 'budget_entry_id', 'id');
    }

    public function prioritasNasional()
    {
        return $this->belongsTo(PrioritasNasional::class, 'prioritas_nasional_id', 'id');
    }

    public function prioritasProvinsi()
    {
        return $this->belongsTo(PrioritasProvinsi::class, 'prioritas_provinsi_id', 'id');
    }

    public function prioritasKabupaten()
    {
        return $this->belongsTo(PrioritasKabupaten::class, 'prioritas_kabupaten_id', 'id');
    }

    /**
     * Completeness checks used by verifiers and the "Laporan Validasi" report.
     * Mirrors the frontend runAutoCheck: priorities, hierarchy + indicators and
     * RAPBD values must be filled; a Subkegiatan change above 50% is a warning.
     *
     * @return array{passed: bool, checks: array<int, array{id: string, status: string}>, sub_diff_pct: float}
     */
    public function autoCheck(): array
    {
        $hasPriorities = $this->prioritas_nasional_id && $this->prioritas_provinsi_id && $this->prioritas_kabupaten_id;
        $hasHierarchy = $this->program_id && $this->indikator_program_id
            && $this->kegiatan_id && $this->indikator_kegiatan_id
            && $this->subkegiatan_id && $this->indikator_subkegiatan_id;
        $hasRapbd = $this->rapbd_program !== null && $this->rapbd_kegiatan !== null && $this->rapbd_subkegiatan !== null;

        $subDiffPct = $this->rapbd_subkegiatan !== null && $this->kua_ppas_subkegiatan > 0
            ? abs(($this->rapbd_subkegiatan - $this->kua_ppas_subkegiatan) / $this->kua_ppas_subkegiatan) * 100
            : 0.0;

        $checks = [
            ['id' => 'chk-prio', 'status' => $hasPriorities ? 'lolos' : 'gagal'],
            ['id' => 'chk-ind', 'status' => $hasHierarchy ? 'lolos' : 'gagal'],
            ['id' => 'chk-pagu', 'status' => $hasRapbd ? 'lolos' : 'gagal'],
            ['id' => 'chk-delta', 'status' => $subDiffPct > 50 ? 'peringatan' : 'lolos'],
        ];

        return [
            'passed' => collect($checks)->every(fn (array $check) => $check['status'] !== 'gagal'),
            'checks' => $checks,
            'sub_diff_pct' => round($subDiffPct, 2),
        ];
    }
}
