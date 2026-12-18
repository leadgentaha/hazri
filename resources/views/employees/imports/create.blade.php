@extends('layouts.app')

@section('title', 'Import employees')
@section('heading', 'Employees')

@section('content')
    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            @include('employees.partials.tabs', ['current' => 'import'])
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" data-dialog-open="csv-guide" class="btn btn-quiet">
                    <svg aria-hidden="true" class="size-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="8" cy="8" r="6"/><path d="M8 7.5v3.5M8 5.2h.01"/></svg>
                    CSV guide
                </button>
                <a href="{{ route('employees.imports.template') }}" class="btn btn-quiet">
                    <svg aria-hidden="true" class="size-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M8 2.5v8M4.5 7 8 10.5 11.5 7M3 13.5h10"/></svg>
                    Download CSV template
                </a>
            </div>
        </div>

        @if ($errors->any())
            <div role="alert" class="max-w-3xl rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                <ul class="list-inside list-disc space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section class="max-w-3xl rounded-xl border border-rule bg-white p-5 sm:p-7">
            <h2 class="text-base font-semibold text-ink">Upload a CSV file</h2>
            <p class="mt-2 text-sm text-ink-soft">
                Imports are limited to 250 rows and 2 MiB per file. Data is validated and previewed before any employee records are created. Rows with errors are skipped and listed in a downloadable report.
            </p>
            <p class="mt-2 text-sm text-ink-soft">
                Required columns: <code class="rounded bg-slate-100 px-1 py-0.5 text-xs text-ink">employee_code, full_name, branch_code, department, designation, joining_date, employment_type</code>.
                Dates must use <code class="rounded bg-slate-100 px-1 py-0.5 text-xs text-ink">YYYY-MM-DD</code>. Optional branch/status/email/phone columns are ignored.
            </p>

            <form method="POST" action="{{ route('employees.imports.preview') }}" enctype="multipart/form-data" class="mt-6 space-y-4">
                @csrf
                <div>
                    <label for="employee-csv" class="mb-1.5 block text-sm font-medium text-ink">CSV file</label>
                    <input id="employee-csv" name="file" type="file" accept=".csv,text/csv" required
                        class="block w-full rounded-lg border border-rule p-1.5 text-sm text-ink file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-sm file:font-medium hover:file:bg-slate-200">
                    <x-field-error name="file" />
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="submit" class="btn btn-primary">Preview import</button>
                    <button type="button" data-dialog-open="csv-guide" class="btn btn-quiet">View column guide</button>
                </div>
            </form>
        </section>
    </div>

    @include('employees.partials.csv-guide-dialog')
@endsection
