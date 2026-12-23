<?php

namespace App\Http\Controllers\Api;

use App\Models\Opd;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\ValidationException;

/**
 * Report definitions (title, columns, rows, totals) built from RecapQuery. The preview,
 * the Excel file and the PDF all call build(), so they always show the same numbers.
 */
class RecapReport
{
    /** @var array<string, string> type => title */
    public const TYPES = [
        'opd_semua' => 'Rekapitulasi Seluruh SKPD',
        'opd_detail' => 'Rekapitulasi per SKPD',
        'prioritas' => 'Rekapitulasi Prioritas',
        'program' => 'Rekapitulasi Program',
        'kegiatan' => 'Rekapitulasi Kegiatan',
        'subkegiatan' => 'Rekapitulasi Subkegiatan',
        'rincian' => 'Rekapitulasi Program, Kegiatan, Subkegiatan, dan Rincian Anggaran',
        'status' => 'Status Pengajuan',
        'perbandingan' => 'Perbandingan KUA-PPAS dan RAPBD Perubahan',
    ];

    /** Report types whose default status filter is "semua" instead of "Disetujui". */
    public const ALL_STATUS_TYPES = ['status'];

    /** Maximum rows rendered in a PDF; larger reports should use Excel. */
    public const PDF_MAX_ROWS = 3000;

    /**
     * @param  array{tingkat?: string|null}  $options
     * @return array{type: string, title: string, subtitle: string, orientation: string, columns: array<int, array{key: string, label: string, type: string}>, rows: Collection|LazyCollection, row_count: int, totals: array<string, int|float|string|null>, totals_label: string, filters: array<string, string>, status_summary: array<string, array<string, int>>, notes: array<int, string>}
     */
    public static function build(string $type, RecapQuery $q, array $options = []): array
    {
        $tingkat = $options['tingkat'] ?? null;
        $base = [
            'type' => $type,
            'title' => self::TYPES[$type],
            'subtitle' => '',
            'orientation' => 'landscape',
            'filters' => $q->filterSummary(),
            'status_summary' => $q->statusBreakdown(),
            'notes' => [],
            'totals_label' => 'TOTAL',
        ];

        $report = match ($type) {
            'opd_semua' => self::opdSemua($q),
            'opd_detail' => self::opdDetail($q),
            'prioritas' => self::prioritas($q, $tingkat ?: 'nasional'),
            'program', 'kegiatan' => self::tier($q, $type),
            'subkegiatan' => self::subkegiatan($q),
            'rincian' => self::rincian($q),
            'status' => self::status($q),
            'perbandingan' => self::perbandingan($q, $tingkat ?: 'subkegiatan'),
        };

        $report = array_merge($base, $report);
        if (! isset($report['row_count'])) {
            $report['row_count'] = $report['rows']->count();
        }

        return $report;
    }

    /**
     * @return array<string, mixed>
     */
    protected static function opdSemua(RecapQuery $q): array
    {
        $rows = $q->opdQuery(sort: 'kode')->toBase()->get()->map(fn ($r) => RecapQuery::presentOpd($r))->values();

        return [
            'subtitle' => '',
            'columns' => [
                self::col('no', 'No', 'int'), self::col('kode', 'Kode SKPD'), self::col('nama', 'Nama SKPD'),
                self::col('jumlah_program', 'Program', 'int'), self::col('jumlah_kegiatan', 'Kegiatan', 'int'),
                self::col('jumlah_subkegiatan', 'Subkegiatan', 'int'), self::col('jumlah_usulan', 'Usulan', 'int'),
                self::col('kua_ppas', 'KUA-PPAS Subkegiatan', 'rupiah'), self::col('rapbd_perubahan', 'Total Anggaran (RAPBD Subkegiatan)', 'rupiah'),
                self::col('status_pengajuan', 'Status Pengajuan'),
            ],
            'rows' => self::number($rows),
            'totals' => self::sumTotals($rows, ['jumlah_usulan', 'kua_ppas', 'rapbd_perubahan']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function opdDetail(RecapQuery $q): array
    {
        if ($q->filters['opd_id'] === null) {
            throw ValidationException::withMessages(['opd_id' => ['Pilih SKPD untuk laporan Rekapitulasi per SKPD.']]);
        }

        $flat = collect();
        $subTotalKua = 0;
        $subTotalRapbd = 0;
        foreach ($q->hierarchy() as $program) {
            $flat->push(self::treeRow($program, 0));
            foreach ($program['children'] as $kegiatan) {
                $flat->push(self::treeRow($kegiatan, 1));
                foreach ($kegiatan['children'] as $sub) {
                    $flat->push(self::treeRow($sub, 2));
                    $subTotalKua += $sub['kua_ppas'];
                    $subTotalRapbd += $sub['rapbd_perubahan'];
                }
            }
        }
        $opd = Opd::withTrashed()->find($q->filters['opd_id']);

        return [
            'subtitle' => $opd ? "{$opd->kode} {$opd->nama}" : '',
            'columns' => [
                self::col('tingkat', 'Tingkat'), self::col('kode', 'Kode'), self::col('nama', 'Uraian'),
                self::col('jumlah_usulan', 'Usulan', 'int'), self::col('kua_ppas', 'KUA-PPAS', 'rupiah'),
                self::col('rapbd_perubahan', 'RAPBD Perubahan', 'rupiah'), self::col('selisih', 'Selisih', 'rupiah'),
                self::col('pct', 'Perubahan (%)', 'pct'), self::col('keterangan', 'Keterangan'),
            ],
            'rows' => $flat,
            'totals_label' => 'TOTAL PAGU SUBKEGIATAN',
            'totals' => ['kua_ppas' => $subTotalKua, 'rapbd_perubahan' => $subTotalRapbd, ...self::diffTotals($subTotalKua, $subTotalRapbd, $flat->isNotEmpty())],
        ];
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    protected static function treeRow(array $node, int $depth): array
    {
        return [
            'tingkat' => $node['tingkat'],
            'kode' => $node['kode'],
            'nama' => str_repeat('    ', $depth).$node['nama'],
            'depth' => $depth,
            'jumlah_usulan' => $node['jumlah_usulan'],
            'kua_ppas' => $node['kua_ppas'],
            'rapbd_perubahan' => $node['rapbd_perubahan'],
            'selisih' => $node['selisih'],
            'pct' => $node['pct'],
            'keterangan' => ($node['konsisten'] ?? true) ? $node['keterangan'] : $node['keterangan'].'; pagu berbeda antar-usulan',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function prioritas(RecapQuery $q, string $tingkat): array
    {
        if (! isset(RecapQuery::PRIORITAS[$tingkat])) {
            throw ValidationException::withMessages(['tingkat' => ['Tingkat prioritas harus nasional, provinsi, atau kabupaten.']]);
        }

        $matrix = $q->prioritasMatrix($tingkat);
        $label = RecapQuery::PRIORITAS[$tingkat][2]; // e.g. Prioritas Nasional
        $tahun = (string) $q->filters['tahun'];
        $groupLabel = mb_strtoupper($label).' '.$tahun;

        $columns = [
            self::col('no', 'NO', 'int'),
            self::col('nama_skpd', 'NAMA SKPD', 'text'),
        ];
        foreach ($matrix['priorities'] as $p) {
            $columns[] = self::col('p_'.$p['id'], $p['label'], 'rupiah');
        }
        $columns[] = self::col('jumlah', 'JUMLAH', 'rupiah');

        $rows = $matrix['rows'];

        return [
            'kind' => 'prioritas_matrix',
            'title' => 'Rekapitulasi '.$label,
            'subtitle' => '',
            'sheet_title' => 'Rekap '.$label,
            'matrix_group_label' => $groupLabel,
            'matrix_priorities' => $matrix['priorities']->all(),
            'columns' => $columns,
            'rows' => $rows,
            'row_count' => $rows->count(),
            'totals' => $matrix['totals'],
            'totals_label' => 'JUMLAH',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function tier(RecapQuery $q, string $level): array
    {
        $rows = $q->sinkronisasiRows();
        $label = $level === 'program' ? 'Program' : 'Kegiatan';

        return [
            'title' => 'Daftar Tindak Lanjut',
            'subtitle' => 'Program/Kegiatan/Sub Kegiatan',
            'sheet_title' => $label,
            'columns' => self::sinkronisasiColumns(),
            'rows' => $rows,
            'row_count' => $rows->count(),
            'totals' => ['pagu' => (int) $rows->sum('pagu')],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function subkegiatan(RecapQuery $q): array
    {
        $rows = $q->sinkronisasiRows();

        return [
            'title' => 'Daftar Tindak Lanjut',
            'subtitle' => 'Program/Kegiatan/Sub Kegiatan',
            'sheet_title' => 'Subkegiatan',
            'columns' => self::sinkronisasiColumns(),
            'rows' => $rows,
            'row_count' => $rows->count(),
            'totals' => ['pagu' => (int) $rows->sum('pagu')],
        ];
    }

    /**
     * Daftar Tindak Lanjut columns.
     *
     * @return array<int, array{key:string,label:string,type:string}>
     */
    protected static function sinkronisasiColumns(): array
    {
        return [
            self::col('no', 'No', 'int'),
            self::col('prioritas_nasional', 'Prioritas Nasional'),
            self::col('program_kegiatan_sub', 'Program/Kegiatan/Sub Kegiatan'),
            self::col('indikator', 'Indikator Program/Kegiatan/Sub Kegiatan'),
            self::col('pagu', 'Pagu Anggaran', 'rupiah'),
            self::col('keterangan', 'Keterangan'),
            self::col('skpd_pelaksana', 'SKPD Pelaksana'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function rincian(RecapQuery $q): array
    {
        $query = $q->rincianQuery();
        $count = (clone $query)->reorder()->count();
        $total = (int) (clone $query)->reorder()->sum('d.jumlah');
        $rows = LazyCollection::make(function () use ($query) {
            $n = 0;
            foreach ($query->cursor() as $r) {
                $n++;
                yield [
                    'no' => $n,
                    'opd' => $r->opd_nama,
                    'program' => trim(($r->prog_kode ?? '').' '.($r->prog_nama ?? '')),
                    'kegiatan' => trim(($r->keg_kode ?? '').' '.($r->keg_nama ?? '')),
                    'subkegiatan' => trim(($r->sub_kode ?? '').' '.($r->sub_nama ?? '')),
                    'uraian' => $r->uraian,
                    'volume' => (float) $r->volume,
                    'satuan' => $r->satuan,
                    'harga_satuan' => (int) $r->harga_satuan,
                    'jumlah' => (int) $r->jumlah,
                    'keterangan' => (string) $r->keterangan,
                    'status' => RecapQuery::displayStatus($r->status),
                ];
            }
        });

        return [
            'subtitle' => '',
            'sheet_title' => 'Rincian Anggaran',
            'columns' => [
                self::col('no', 'No', 'int'),
                self::col('opd', 'SKPD'),
                self::col('program', 'Program'),
                self::col('kegiatan', 'Kegiatan'),
                self::col('subkegiatan', 'Subkegiatan'),
                self::col('uraian', 'Uraian Rincian'),
                self::col('volume', 'Volume', 'number'),
                self::col('satuan', 'Satuan'),
                self::col('harga_satuan', 'Harga Satuan', 'rupiah'),
                self::col('jumlah', 'Jumlah', 'rupiah'),
                self::col('keterangan', 'Keterangan'),
                self::col('status', 'Status'),
            ],
            'rows' => $rows,
            'row_count' => $count,
            'totals' => ['jumlah' => $total],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function status(RecapQuery $q): array
    {
        $rows = $q->usulanRows();

        return [
            'subtitle' => '',
            'columns' => [
                self::col('no', 'No', 'int'), self::col('opd', 'SKPD'), self::col('nomor_urut', 'No Usulan', 'int'),
                self::col('kode', 'Kode Subkegiatan'), self::col('nama', 'Subkegiatan'), self::col('status', 'Status'),
                self::col('submitted_at', 'Tanggal Diajukan', 'date'), self::col('verified_at', 'Tanggal Diputus', 'date'),
                self::col('verifikator', 'Verifikator'), self::col('rapbd_perubahan', 'RAPBD Subkegiatan', 'rupiah'),
            ],
            'rows' => self::number($rows),
            'totals' => self::sumTotals($rows, ['rapbd_perubahan']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function perbandingan(RecapQuery $q, string $tingkat): array
    {
        $labels = ['opd' => 'SKPD', 'program' => 'Program', 'kegiatan' => 'Kegiatan', 'subkegiatan' => 'Subkegiatan', 'usulan' => 'Usulan'];
        if (! isset($labels[$tingkat])) {
            throw ValidationException::withMessages(['tingkat' => ['Tingkat perbandingan tidak dikenal.']]);
        }
        $rows = $q->perbandinganRows($tingkat);
        $kua = (int) $rows->sum('kua_ppas');
        $rapbd = (int) $rows->sum('rapbd_perubahan');

        return [
            'title' => 'Perbandingan KUA-PPAS dan RAPBD Perubahan per '.$labels[$tingkat],
            'subtitle' => '',
            'columns' => array_values(array_filter([
                self::col('no', 'No', 'int'),
                $tingkat === 'usulan' ? self::col('opd', 'SKPD') : null,
                self::col('kode', 'Kode'), self::col('nama', 'Uraian'),
                self::col('kua_ppas', 'KUA-PPAS', 'rupiah'), self::col('rapbd_perubahan', 'RAPBD Perubahan', 'rupiah'),
                self::col('selisih', 'Selisih', 'rupiah'), self::col('pct', 'Perubahan (%)', 'pct'), self::col('keterangan', 'Keterangan'),
            ])),
            'rows' => self::number($rows),
            'totals' => ['kua_ppas' => $kua, 'rapbd_perubahan' => $rapbd, ...self::diffTotals($kua, $rapbd, $rows->isNotEmpty())],
        ];
    }

    /**
     * @return array{key: string, label: string, type: string}
     */
    protected static function col(string $key, string $label, string $type = 'text'): array
    {
        return ['key' => $key, 'label' => $label, 'type' => $type];
    }

    protected static function number(Collection $rows): Collection
    {
        return $rows->values()->map(fn (array $r, int $i) => ['no' => $i + 1, ...$r]);
    }

    /**
     * @param  array<int, string>  $keys
     * @return array<string, int>
     */
    protected static function sumTotals(Collection $rows, array $keys): array
    {
        return collect($keys)->mapWithKeys(fn (string $k) => [$k => (int) $rows->sum($k)])->all();
    }

    /**
     * @return array{selisih: int|null, pct: float|null, keterangan: string}
     */
    protected static function diffTotals(int $kua, int $rapbd, bool $hasData): array
    {
        return RecapQuery::diff($kua, $hasData ? $rapbd : null);
    }
}
