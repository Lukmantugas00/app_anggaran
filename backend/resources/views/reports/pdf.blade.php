@php
    $rupiah = fn ($v) => $v === null || $v === '' ? '-' : ((int) $v < 0 ? '-' : '').'Rp '.number_format(abs((int) $v), 0, ',', '.');
    $pct = fn ($v) => $v === null || $v === '' ? '-' : number_format((float) $v, 2, ',', '.').'%';
    $num = fn ($v) => $v === null || $v === '' ? '-' : number_format((float) $v, (floor((float) $v) == (float) $v) ? 0 : 2, ',', '.');
    $date = fn ($v) => $v ? \Carbon\Carbon::parse($v)->timezone('Asia/Jakarta')->format('d/m/Y H:i') : '-';
    $fmt = function ($v, string $type) use ($rupiah, $pct, $num, $date) {
        return match ($type) {
            'rupiah' => $rupiah($v),
            'pct' => $pct($v),
            'int' => $v === null ? '-' : number_format((int) $v, 0, ',', '.'),
            'number' => $num($v),
            'date' => $date($v),
            default => (string) ($v ?? ''),
        };
    };
    $right = ['rupiah', 'pct', 'int', 'number'];
    $logoSrc = null;
    if (! empty($identity['logo_path']) && is_file($identity['logo_path'])) {
        $logoSrc = 'data:image/png;base64,'.base64_encode(file_get_contents($identity['logo_path']));
    }
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $report['title'] }}</title>
    <style>
        @page { margin: 14mm 12mm 16mm 12mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: {{ $orientation === 'landscape' ? '7.4pt' : '8pt' }}; color: #0f172a; }
        .kop { border-bottom: 3px double #0f172a; padding-bottom: 6px; margin-bottom: 8px; }
        .kop-table { width: 100%; border-collapse: collapse; }
        .kop-table td { vertical-align: middle; }
        .kop-logo { width: 72px; text-align: center; }
        .kop-logo img { width: 58px; height: auto; }
        .kop-text { text-align: center; padding-right: 72px; }
        .kop-line1 { font-size: 12pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.3px; }
        .kop-line2 { font-size: 12pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.2px; margin-top: 1px; }
        .kop-line3 { font-size: 7.2pt; margin-top: 3px; color: #1e293b; }
        h1 { font-size: 10.5pt; text-align: center; margin: 8px 0 2px; text-transform: uppercase; }
        .subtitle { text-align: center; color: #475569; font-size: 7.5pt; margin-bottom: 6px; }
        table.info td { padding: 0 6px 1px 0; font-size: 7.5pt; vertical-align: top; }
        table.data { width: 100%; border-collapse: collapse; margin-top: 6px; }
        table.data th { background: #0f213e; color: #fff; font-weight: bold; padding: 4px 3px; border: 0.5px solid #94a3b8; text-align: center; }
        table.data td { padding: 3px; border: 0.5px solid #cbd5e1; vertical-align: top; word-wrap: break-word; }
        table.data thead { display: table-header-group; }
        table.data tr { page-break-inside: avoid; }
        table.data tr.total td { background: #e2e8f0; font-weight: bold; }
        tr.depth-0 td { font-weight: bold; background: #f1f5f9; }
        tr.depth-1 td { font-weight: bold; }
        .r { text-align: right; white-space: nowrap; }
        .summary { margin-top: 10px; width: 60%; border-collapse: collapse; }
        .summary th, .summary td { border: 0.5px solid #cbd5e1; padding: 2px 4px; font-size: 7.2pt; }
        .summary th { background: #f1f5f9; }
        .notes { margin-top: 8px; font-size: 6.8pt; color: #475569; }
        .footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 6.8pt; color: #64748b; border-top: 0.5px solid #cbd5e1; padding-top: 2px; }
    </style>
</head>
<body>
    <div class="footer">
        {{ $identity['aplikasi'] }} &bull; {{ $report['title'] }} &bull; Dicetak {{ $generatedAt->format('d/m/Y H:i') }} WIB
    </div>

    <div class="kop">
        <table class="kop-table">
            <tr>
                <td class="kop-logo">
                    @if ($logoSrc)
                        <img src="{{ $logoSrc }}" alt="Logo">
                    @endif
                </td>
                <td class="kop-text">
                    <div class="kop-line1">{{ $identity['kop_line1'] ?? $identity['instansi'] }}</div>
                    <div class="kop-line2">{{ $identity['kop_line2'] ?? '' }}</div>
                    @if (! empty($identity['kop_line3']))
                        <div class="kop-line3">{{ $identity['kop_line3'] }}</div>
                    @endif
                </td>
            </tr>
        </table>
    </div>

    <h1>{{ $report['title'] }}</h1>
    @if ($report['subtitle'])
        <div class="subtitle">{{ $report['subtitle'] }}</div>
    @endif

    <table class="info">
        @foreach ($report['filters'] as $label => $value)
            <tr><td><strong>{{ $label }}</strong></td><td>: {{ $value }}</td></tr>
        @endforeach
        <tr><td><strong>Tanggal Pembuatan</strong></td><td>: {{ $generatedAt->format('d/m/Y H:i') }} WIB</td></tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                @foreach ($report['columns'] as $col)
                    <th>{{ $col['label'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr class="{{ isset($row['depth']) ? 'depth-'.$row['depth'] : '' }}">
                    @foreach ($report['columns'] as $col)
                        <td class="{{ in_array($col['type'], $right, true) ? 'r' : '' }}" @if ($col['key'] === 'nama' && ! empty($row['depth'])) style="padding-left: {{ 3 + $row['depth'] * 10 }}px;" @endif>{{ $col['key'] === 'nama' ? ltrim((string) ($row['nama'] ?? '')) : $fmt($row[$col['key']] ?? null, $col['type']) }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($report['columns']) }}" style="text-align:center;color:#64748b;">Tidak ada data pada filter ini.</td></tr>
            @endforelse
            <tr class="total">
                @foreach ($report['columns'] as $i => $col)
                    @if ($i === 0)
                        <td>{{ $report['totals_label'] }}</td>
                    @else
                        <td class="{{ in_array($col['type'], $right, true) ? 'r' : '' }}">{{ array_key_exists($col['key'], $report['totals']) ? $fmt($report['totals'][$col['key']], $col['type']) : '' }}</td>
                    @endif
                @endforeach
            </tr>
        </tbody>
    </table>

    <table class="summary">
        <thead>
            <tr><th colspan="4" style="text-align:left;">Ringkasan per status (pagu Subkegiatan, tanpa filter status)</th></tr>
            <tr><th>Status</th><th>Jumlah Usulan</th><th>KUA-PPAS</th><th>RAPBD Perubahan</th></tr>
        </thead>
        <tbody>
            @foreach (\App\Http\Controllers\Api\RecapQuery::printableSummary($report['status_summary']) as $status => $s)
                <tr>
                    <td>{{ $status }}</td>
                    <td class="r">{{ number_format($s['jumlah'], 0, ',', '.') }}</td>
                    <td class="r">{{ $rupiah($s['kua_ppas']) }}</td>
                    <td class="r">{{ $rupiah($s['rapbd_perubahan']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="notes">
        @foreach ($report['notes'] as $note)
            <div>Catatan: {{ $note }}</div>
        @endforeach
    </div>

    <table style="width:100%; margin-top:28px; border-collapse:collapse; page-break-inside:avoid;">
        <tr>
            <td style="width:58%;"></td>
            <td style="width:42%; text-align:center; font-size:7.5pt; color:#0f172a;">
                <div>Mengetahui,</div>
                <div style="font-weight:bold;">Ketua Tim Anggaran Pemerintah Daerah</div>
                <div style="height:56px;"></div>
                <div style="border-top:0.5px solid #475569; padding-top:3px; font-weight:bold;">Pejabat Penandatangan</div>
                <div style="font-size:6.8pt; color:#475569;">NIP. ........................................</div>
            </td>
        </tr>
    </table>
</body>
</html>
