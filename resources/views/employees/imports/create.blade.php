@extends('layouts.app')

@section('title', 'Import employees')
@section('heading', 'Import employees')

@section('content')
    <div class="mb-6">
        <a href="{{ route('employees.index') }}" class="text-sm font-medium text-teal-800 hover:text-teal-950">← Back to directory</a>
    </div>

    @if ($errors->any())
        <div role="alert" class="mb-5 max-w-3xl rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <ul class="list-inside list-disc space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <section class="max-w-3xl rounded-2xl border border-slate-200 bg-white p-5 sm:p-7">
        <h2 class="text-base font-semibold">Upload a CSV file</h2>
        <p class="mt-2 text-sm text-slate-600">Imports are limited to 250 rows and 2 MiB per file. Data is validated and previewed before any employee records are created. Rows with errors are skipped and listed in a downloadable report.</p>
        <p class="mt-2 text-sm text-slate-600">
            Required columns: <code>employee_code, full_name, branch_code, department, designation, joining_date, employment_type</code>.
            Dates must use <code>YYYY-MM-DD</code>.             Optional branch/status/email/phone columns are ignored.
        </p>
        <a href="{{ route('employees.imports.template') }}" class="mt-4 inline-flex text-sm font-medium text-teal-800 underline hover:text-teal-950">Download CSV template</a>

        <form method="POST" action="{{ route('employees.imports.preview') }}" enctype="multipart/form-data" class="mt-6 space-y-4">
            @csrf
            <div>
                <label for="employee-csv" class="mb-1.5 block text-sm font-medium text-slate-700">CSV file</label>
                <input id="employee-csv" name="file" type="file" accept=".csv,text/csv" required class="block w-full text-sm text-slate-700 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-sm file:font-medium">
                @error('file') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="rounded-lg bg-teal-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-teal-800">Preview import</button>
        </form>
    </section>
@endsection
