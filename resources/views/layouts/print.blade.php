<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Print report' }} · Hazri</title>
    <style>
        @page {
            size: A4 {{ $orientation ?? 'portrait' }};
            margin: 12mm;
        }
        * { box-sizing: border-box; }
        body {
            color: #14213d;
            background: #ffffff;
            font: 12px/1.45 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            margin: 0 auto;
            max-width: {{ ($orientation ?? 'portrait') === 'landscape' ? '1100px' : '790px' }};
            padding: 16px 20px 32px;
        }
        .toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 10px 14px;
            margin-bottom: 18px;
            border: 1px solid #dde2ea;
            border-radius: 10px;
            background: #f8fafc;
        }
        .btn-print {
            background: #14306b;
            color: #ffffff;
            border: 0;
            border-radius: 7px;
            padding: 7px 14px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
        }
        .btn-quiet {
            background: #ffffff;
            color: #14213d;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            padding: 6px 12px;
            font-size: 12px;
            font-weight: 500;
            text-decoration: none;
            cursor: pointer;
        }
        .doc-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            border-bottom: 2px solid #14306b;
            padding-bottom: 10px;
            margin-bottom: 14px;
        }
        .doc-title { font-size: 18px; font-weight: 700; margin: 0; color: #14213d; }
        .doc-sub { font-size: 11px; color: #4f5a73; margin: 3px 0 0; }
        .doc-meta { text-align: right; font-size: 10.5px; color: #4f5a73; white-space: nowrap; }
        .filters-bar {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-bottom: 12px;
        }
        .filter-chip {
            display: inline-block;
            border: 1px solid #dde2ea;
            background: #f8fafc;
            border-radius: 999px;
            padding: 2px 9px;
            font-size: 10.5px;
            color: #334155;
        }
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 8px;
            margin-bottom: 14px;
        }
        .kpi-card {
            border: 1px solid #dde2ea;
            border-radius: 8px;
            padding: 8px 10px;
            break-inside: avoid;
        }
        .kpi-label { font-size: 10px; text-transform: uppercase; letter-spacing: .04em; color: #4f5a73; margin: 0; }
        .kpi-val { font-size: 16px; font-weight: 700; margin: 2px 0 0; font-variant-numeric: tabular-nums; }
        .kpi-sub { font-size: 10px; color: #4f5a73; margin: 2px 0 0; }
        h2 { font-size: 13px; font-weight: 700; margin: 16px 0 6px; color: #14213d; }
        table { border-collapse: collapse; width: 100%; margin-bottom: 12px; }
        thead { display: table-header-group; }
        tr { break-inside: avoid; }
        th, td {
            border: 1px solid #dde2ea;
            padding: 5px 7px;
            text-align: left;
            vertical-align: top;
            font-size: 11px;
        }
        th { background: #f1f5f9; font-weight: 600; color: #334155; font-size: 10px; text-transform: uppercase; letter-spacing: .03em; }
        .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        .muted { color: #64748b; }
        .badge {
            display: inline-block;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            padding: 1px 5px;
            font-size: 9.5px;
            font-weight: 600;
            text-transform: uppercase;
        }
        .card-block {
            border: 1px solid #dde2ea;
            border-radius: 8px;
            padding: 12px 14px;
            margin-bottom: 12px;
            break-inside: avoid;
        }
        .dl-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px 16px; }
        .dl-row { display: flex; justify-content: space-between; gap: 8px; border-bottom: 1px dashed #e2e8f0; padding: 3px 0; font-size: 11px; }
        .page-break { page-break-after: always; break-after: page; }
        .trunc-note { font-size: 10.5px; color: #92400e; background: #fffbeb; border: 1px solid #fde68a; border-radius: 6px; padding: 6px 10px; margin-bottom: 10px; }
        @media print {
            body { margin: 0; max-width: none; padding: 0; }
            .no-print { display: none !important; }
        }
    </style>
    @stack('print-styles')
</head>
<body>
    <div class="toolbar no-print">
        <div style="display:flex;align-items:center;gap:8px;">
            <button type="button" class="btn-print" onclick="window.print()">Print A4</button>
            @if (!empty($backUrl))
                <a href="{{ $backUrl }}" class="btn-quiet">Back</a>
            @endif
            <button type="button" class="btn-quiet" onclick="window.close()">Close</button>
        </div>
        <span class="muted" style="font-size:11px;">A4 {{ ucfirst($orientation ?? 'portrait') }} · Ready to print</span>
    </div>

    <header class="doc-header">
        <div>
            <h1 class="doc-title">{{ $title ?? 'Hazri Report' }}</h1>
            @if (!empty($subtitle))
                <p class="doc-sub">{{ $subtitle }}</p>
            @endif
        </div>
        <div class="doc-meta">
            <div><strong>Hazri HRMS</strong></div>
            <div>Generated: {{ now()->format('j M Y, H:i') }}</div>
            @if (auth()->check())
                <div>By: {{ auth()->user()->name }}</div>
            @endif
        </div>
    </header>

    @if (!empty($appliedFilters))
        <div class="filters-bar">
            @foreach ($appliedFilters as $label => $value)
                <span class="filter-chip"><strong>{{ $label }}:</strong> {{ $value }}</span>
            @endforeach
        </div>
    @endif

    @yield('content')

    @if (request()->boolean('autoprint'))
        <script>
            window.addEventListener('load', () => window.print());
        </script>
    @endif
</body>
</html>
