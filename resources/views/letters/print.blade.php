<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $letter->title }} · {{ $letter->document_number }}</title>
    <style>
        body { color: #0f172a; font: 15px/1.65 system-ui, sans-serif; margin: 2rem auto; max-width: 760px; padding: 0 1rem; }
        .toolbar { margin-bottom: 2rem; }
        .body { min-height: 28rem; white-space: pre-wrap; }
        @media print { body { margin: 0; max-width: none; padding: 0; } .toolbar { display: none; } }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="window.print()">Print / save as PDF</button>
        <a href="{{ route('letters.index') }}">Back to letters</a>
    </div>
    <header>
        <p>{{ $letter->document_number }} · {{ $letter->issued_on->format('M j, Y') }}</p>
        <h1>{{ $letter->title }}</h1>
        <p>{{ $letter->employee->full_name }} · {{ $letter->employee->employee_code }}</p>
    </header>
    <main class="body">{{ $letter->rendered_body }}</main>
</body>
</html>
