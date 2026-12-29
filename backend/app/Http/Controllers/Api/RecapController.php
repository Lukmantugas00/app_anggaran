<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * FASE 6: rekapitulasi (SKPD, prioritas, hierarki) plus report preview and Excel/PDF export.
 * Every number comes from RecapQuery; the browser only displays it.
 */
class RecapController extends Controller
{
    /**
     * Paginated recap per SKPD (search, sort, status counts) with totals of the whole filtered scope.
     */
    public function opd(Request $request): JsonResponse
    {
        $q = RecapQuery::fromRequest($request);
        $request->validate([
            'per_page' => 'nullable|integer|min:1|max:200',
            'page' => 'nullable|integer|min:1',
            'search' => 'nullable|string|max:150',
            'sort' => 'nullable|string|in:kode,nama,rapbd_perubahan,kua_ppas,jumlah_usulan,jumlah_subkegiatan',
            'dir' => 'nullable|string|in:asc,desc',
        ]);

        $sort = $request->query('sort', 'kode');
        $dir = $request->query('dir', 'asc');
        $perPage = (int) $request->query('per_page', 25);

        $paginator = $q->opdQuery($request->query('search'), $sort, $dir)
            ->paginate($perPage)
            ->through(fn ($row) => RecapQuery::presentOpd($row));

        return response()->json([
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'totals' => $q->totals($request->query('search')),
            'filters' => $q->filterSummary(),
            'status_summary' => $q->statusBreakdown(),
        ]);
    }

    public function opdDetail(Request $request): JsonResponse
    {
        $q = RecapQuery::fromRequest($request);
        $request->validate(['opd_id' => 'required|integer']);

        $opdId = (int) $request->query('opd_id');
        $opd = $q->opdQuery()
            ->where('opd.id', $opdId)
            ->toBase()
            ->first();

        abort_unless($opd, 404, 'SKPD tidak ditemukan pada cakupan ini.');

        return response()->json([
            'opd' => RecapQuery::presentOpd($opd),
            'items' => $q->hierarchy($opdId),
            'status_summary' => $q->statusBreakdown($opdId),
            'filters' => $q->filterSummary(),
        ]);
    }

    public function prioritas(Request $request): JsonResponse
    {
        $q = RecapQuery::fromRequest($request);
        $request->validate(['tingkat' => 'required|in:nasional,provinsi,kabupaten'], [], ['tingkat' => 'tingkat prioritas']);

        return response()->json([
            'tingkat' => $request->query('tingkat'),
            'label' => RecapQuery::PRIORITAS[$request->query('tingkat')][2],
            'data' => $q->prioritasRows($request->query('tingkat'))->values(),
            'filters' => $q->filterSummary(),
            'status_summary' => $q->statusBreakdown(),
        ]);
    }

    /**
     * Report preview (same payload shape for every type) so the browser and the export
     * render the exact same columns, rows, and totals.
     */
    public function preview(Request $request): JsonResponse
    {
        [$type, $q, $options] = $this->reportInput($request);
        $request->validate(['per_page' => 'nullable|integer|min:1|max:200', 'page' => 'nullable|integer|min:1']);
        $report = RecapReport::build($type, $q, $options);

        $perPage = (int) $request->query('per_page', 50);
        $page = (int) $request->query('page', 1);
        $total = $report['row_count'];

        return response()->json([
            'meta' => collect($report)->except(['rows'])->all(),
            'data' => $report['rows']->skip(($page - 1) * $perPage)->take($perPage)->values()->all(),
            'current_page' => $page,
            'last_page' => max(1, (int) ceil($total / $perPage)),
            'per_page' => $perPage,
            'total' => $total,
        ]);
    }

    /**
     * Excel (.xlsx) or PDF download of a report.
     */
    public function export(Request $request): Response|StreamedResponse|JsonResponse
    {
        $request->validate(['format' => 'required|in:xlsx,pdf'], [], ['format' => 'format berkas']);
        [$type, $q, $options] = $this->reportInput($request);
        $report = RecapReport::build($type, $q, $options);
        $identity = $this->identity();

        $this->log($request, $report, $request->query('format'));

        if ($request->query('format') === 'pdf') {
            if ($report['row_count'] > RecapReport::PDF_MAX_ROWS) {
                return response()->json([
                    'message' => 'Laporan berisi '.$report['row_count'].' baris, melebihi batas PDF ('.RecapReport::PDF_MAX_ROWS.' baris). Persempit filter atau unduh versi Excel.',
                ], 422);
            }

            $fileBase = Str::slug($report['title'].' '.$q->filters['tahun'], '_');

            return $this->pdf($report, $identity, $request->user()->name, "{$fileBase}.pdf");
        }

        $hierarchy = ['program', 'kegiatan', 'subkegiatan', 'rincian'];
        $prioritasLevels = ['nasional', 'provinsi', 'kabupaten'];
        $reports = in_array($type, $hierarchy, true)
            ? array_map(fn (string $t) => $t === $type ? $report : RecapReport::build($t, $q, $options), $hierarchy)
            : ($type === 'prioritas'
                ? array_map(fn (string $t) => RecapReport::build('prioritas', $q, array_merge($options, ['tingkat' => $t])), $prioritasLevels)
                : [$report]);
        $titleBase = count($reports) > 1
            ? ($type === 'prioritas' ? 'Rekapitulasi Prioritas' : 'Rekapitulasi Program, Kegiatan, Subkegiatan, dan Rincian Anggaran')
            : $report['title'];
        $fileBase = Str::slug($titleBase.' '.$q->filters['tahun'], '_');
        $spreadsheet = RecapExcel::buildMany($reports, $identity, $request->user()->name);

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, "{$fileBase}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * @return array{0: string, 1: RecapQuery, 2: array{tingkat: string|null}}
     */
    protected function reportInput(Request $request): array
    {
        $request->validate([
            'type' => 'required|in:'.implode(',', array_keys(RecapReport::TYPES)),
            'tingkat' => 'nullable|string|in:nasional,provinsi,kabupaten,opd,program,kegiatan,subkegiatan,usulan',
        ], [], ['type' => 'jenis laporan', 'tingkat' => 'tingkat']);
        $type = $request->query('type');
        $defaultStatus = in_array($type, RecapReport::ALL_STATUS_TYPES, true) ? 'semua' : 'Disetujui';

        return [$type, RecapQuery::fromRequest($request, $defaultStatus), ['tingkat' => $request->query('tingkat')]];
    }

    /**
     * Identity printed on every report (from the application settings).
     *
     * @return array{instansi: string, aplikasi: string, subjudul: string, kop_line1: string, kop_line2: string, kop_line3: string, logo_path: string|null}
     */
    protected function identity(): array
    {
        $settings = Setting::whereIn('key', ['instansi_name', 'app_name', 'app_subtitle', 'kop_line1', 'kop_line2', 'kop_line3'])->pluck('value', 'key');
        $clean = fn ($v, string $fallback) => is_string($v) && $v !== '' ? trim($v, '"') : $fallback;

        $logo = public_path('logo_kop.png');
        if (! is_file($logo)) {
            $logo = public_path('lambang.png');
        }

        return [
            'instansi' => $clean($settings['instansi_name'] ?? null, 'Pemerintah Daerah'),
            'aplikasi' => $clean($settings['app_name'] ?? null, config('app.name')),
            'subjudul' => $clean($settings['app_subtitle'] ?? null, ''),
            'kop_line1' => $clean($settings['kop_line1'] ?? null, 'PEMERINTAH KABUPATEN TAPIN'),
            'kop_line2' => $clean($settings['kop_line2'] ?? null, 'BADAN KEUANGAN DAN ASET DAERAH'),
            'kop_line3' => $clean($settings['kop_line3'] ?? null, 'Jl. Datu Nuraya Rt.01 Kel.Rangda Malingkung Kawasan Rantau Baru, 71114'),
            'logo_path' => is_file($logo) ? $logo : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $report
     * @param  array<string, string|null>  $identity
     */
    protected function pdf(array $report, array $identity, string $userName, string $fileName): Response
    {
        $orientation = count($report['columns']) <= 6 ? 'portrait' : $report['orientation'];
        $pdf = Pdf::loadView('reports.pdf', [
            'report' => $report,
            'rows' => $report['rows']->all(),
            'identity' => $identity,
            'userName' => $userName,
            'generatedAt' => now()->timezone('Asia/Jakarta'),
            'orientation' => $orientation,
        ])->setPaper('a4', $orientation)
            // Embed only the glyphs used (keeps the file small) and never fetch remote resources.
            ->setOption(['isFontSubsettingEnabled' => true, 'isRemoteEnabled' => false]);

        $dompdf = $pdf->getDomPDF();
        $dompdf->render();
        $canvas = $dompdf->getCanvas();
        $canvas->page_script(function (int $page, int $pageCount, $canvas, $fontMetrics) use ($orientation): void {
            $size = 7;
            $font = $fontMetrics->getFont('DejaVu Sans', 'normal');
            $text = "Halaman {$page} dari {$pageCount}";
            $width = $fontMetrics->getTextWidth($text, $font, $size);
            $x = $orientation === 'landscape' ? 800 - $width : 553 - $width;
            $canvas->text($x, $orientation === 'landscape' ? 565 : 812, $text, $font, $size, [0.39, 0.45, 0.55]);
        });

        return $pdf->download($fileName);
    }

    /** @param  array<string, mixed>  $report */
    protected function log(Request $request, array $report, string $format): void
    {
        // ReportLog::create([
        //     'user_id' => $request->user()->id,
        //     'report_type' => $report['type'],
        //     'filters' => [
        //         'tahun' => $request->query('tahun'),
        //         'status' => $request->query('status'),
        //         'opd_id' => $request->query('opd_id'),
        //         'prioritas' => [
        //             'nasional' => $request->query('prioritas_nasional_id'),
        //             'provinsi' => $request->query('prioritas_provinsi_id'),
        //             'kabupaten' => $request->query('prioritas_kabupaten_id'),
        //         ],
        //         'format' => $format,
        //     ],
        //     'row_count' => $report['row_count'],
        //     'created_at' => now(),
        // ]);
    }
}
