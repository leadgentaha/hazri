@php($isPdf = $forPdf ?? false)
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $letter->title }} · {{ $letter->document_number }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            color: #14213d;
            background: {{ $isPdf ? '#ffffff' : '#f4f5f2' }};
            font: 14px/1.65 {{ $isPdf ? "'DejaVu Sans', sans-serif" : "'Schibsted Grotesk', ui-sans-serif, system-ui, sans-serif" }};
            margin: 0;
            padding: {{ $isPdf ? '0' : '1.5rem 1rem 3rem' }};
        }
        .toolbar {
            max-width: 780px;
            margin: 0 auto 1.25rem;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            background: #ffffff;
            border: 1px solid #dde2ea;
            border-radius: 12px;
            padding: 0.75rem 1rem;
        }
        .toolbar-actions { display: flex; flex-wrap: wrap; gap: 0.5rem; align-items: center; }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            border-radius: 8px;
            padding: 0.5rem 0.9rem;
            font-size: 0.875rem;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid #dde2ea;
            background: #ffffff;
            color: #14213d;
        }
        .btn:hover { background: #edf1fa; }
        .btn-primary { background: #1b3c7e; border-color: #1b3c7e; color: #ffffff; }
        .btn-primary:hover { background: #14306b; }
        .notice {
            max-width: 780px;
            margin: 0 auto 1rem;
            background: #ecf5ee;
            border: 1px solid #b2d4ba;
            color: #255633;
            border-radius: 10px;
            padding: 0.65rem 1rem;
            font-size: 0.875rem;
            font-weight: 500;
        }
        .sheet {
            max-width: 780px;
            margin: 0 auto;
            background: #ffffff;
            {{ $isPdf ? '' : 'border: 1px solid #dde2ea; border-radius: 4px; padding: 3rem 3.5rem;' }}
            {{ $isPdf ? 'padding: 1rem 1.5rem;' : '' }}
        }
        .letterhead {
            border-bottom: 2px solid #14306b;
            padding-bottom: 1rem;
            display: table;
            width: 100%;
        }
        .letterhead-left { display: table-cell; vertical-align: top; }
        .letterhead-right { display: table-cell; vertical-align: top; text-align: right; font-size: 12px; color: #4f5a73; }
        .org-name { font-size: 20px; font-weight: 700; color: #14213d; margin: 0; letter-spacing: -0.01em; }
        .org-branch { font-size: 12px; color: #4f5a73; margin: 2px 0 0; }
        .doc-num { font-family: ui-monospace, monospace; color: #14213d; font-weight: 600; }
        .meta-bar {
            margin-top: 1.25rem;
            padding: 0.65rem 0.9rem;
            background: #f6f7f9;
            border: 1px solid #dde2ea;
            border-radius: 6px;
            font-size: 12px;
            color: #4f5a73;
        }
        .meta-bar strong { color: #14213d; }
        .letter-title {
            margin: 2rem 0 1.25rem;
            text-align: center;
            font-size: 16px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #14213d;
        }
        .body {
            min-height: 22rem;
            white-space: pre-wrap;
            word-wrap: break-word;
            font-size: 14px;
            line-height: 1.7;
            color: #14213d;
        }
        .signature {
            margin-top: 3.5rem;
            width: 240px;
        }
        .sig-line {
            border-top: 1px solid #4f5a73;
            padding-top: 0.4rem;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #4f5a73;
        }
        .sig-name { margin: 0.25rem 0 0; font-weight: 700; font-size: 14px; color: #14213d; }
        .sig-title { margin: 0; font-size: 12px; color: #4f5a73; }
        .footer-note {
            margin-top: 3rem;
            padding-top: 0.75rem;
            border-top: 1px solid #dde2ea;
            font-size: 11px;
            color: #66728b;
        }
        @media print {
            body { background: #ffffff; padding: 0; }
            .toolbar, .notice { display: none !important; }
            .sheet { border: none; padding: 0; max-width: none; }
        }
    </style>
</head>
<body>
    @unless ($isPdf)
        <div class="toolbar">
            <a href="{{ route('letters.index') }}" class="btn">← Back to HR letters</a>
            <div class="toolbar-actions">
                <a href="{{ route('letters.pdf', $letter) }}" class="btn">Download PDF</a>
                <button type="button" onclick="window.print()" class="btn btn-primary">Print letter</button>
            </div>
        </div>
        @if (session('letter_issued'))
            <div class="notice" role="status">
                Letter {{ $letter->document_number }} issued and saved as an encrypted snapshot. You can print it or download the PDF below.
            </div>
        @endif
    @endunless

    <article class="sheet">
        <header class="letterhead">
            <div class="letterhead-left">
                <p class="org-name">{{ config('app.name') }}</p>
                @if ($letter->employee?->branch)
                    <p class="org-branch">{{ $letter->employee->branch->name }}{{ $letter->employee->branch->address ? ' · '.$letter->employee->branch->address : '' }}</p>
                @endif
            </div>
            <div class="letterhead-right">
                <div class="doc-num">Ref: {{ $letter->document_number }}</div>
                <div>Issued {{ $letter->issued_on->format('j F Y') }}</div>
            </div>
        </header>

        <div class="meta-bar">
            <strong>{{ $letter->employee->full_name }}</strong>
            · {{ $letter->employee->employee_code }}
            @if ($letter->employee->designation) · {{ $letter->employee->designation->name }} @endif
            @if ($letter->employee->department) · {{ $letter->employee->department->name }} @endif
        </div>

        <h1 class="letter-title">{{ $letter->title }}</h1>

        <main class="body">{{ $letter->rendered_body }}</main>

        <div class="signature">
            <div class="sig-line">Authorized signature</div>
            @if ($letter->template?->signatory_name)
                <p class="sig-name">{{ $letter->template->signatory_name }}</p>
            @endif
            @if ($letter->template?->signatory_title)
                <p class="sig-title">{{ $letter->template->signatory_title }}</p>
            @endif
        </div>

        <footer class="footer-note">
            Document {{ $letter->document_number }} · Template {{ $letter->template_name }}{{ $letter->template_version ? ' v'.$letter->template_version : '' }}
        </footer>
    </article>
</body>
</html>
