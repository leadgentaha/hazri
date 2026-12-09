@extends('layouts.app')

@section('title', 'Employee import preview')
@section('heading', 'Employee import preview')

@section('content')
    <div class="mb-6">
        <a href="{{ route('employees.imports.create') }}" class="text-sm font-medium text-teal-800 hover:text-teal-950">← Start another import</a>
    </div>

    @if ($errors->any())
        <div role="alert" class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <ul class="list-inside list-disc space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 sm:p-7">
        <h2 class="text-base font-semibold">Preview summary</h2>
        <p class="mt-2 text-sm text-slate-600">{{ $batch->valid_row_count }} valid row(s), {{ $batch->error_row_count }} row(s) with errors.</p>
        @if ($batch->status === 'completed')
            <p class="mt-3 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-800">This batch was imported on {{ $batch->completed_at->format('M j, Y H:i') }}. It cannot be processed again.</p>
        @elseif ($batch->error_row_count > 0)
            <a href="{{ route('employees.imports.errors', $batch) }}" class="mt-3 inline-flex text-sm font-medium text-teal-800 underline hover:text-teal-950">Download row error report</a>
        @endif
        @if ($batch->status === 'previewed' && $batch->valid_row_count > 0)
            <form method="POST" action="{{ route('employees.imports.commit', $batch) }}" class="mt-5" onsubmit="return confirm('Import the valid rows shown in this preview? Rows with errors will be skipped.');">
                @csrf
                <button type="submit" class="rounded-lg bg-teal-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-teal-800">Import {{ $batch->valid_row_count }} valid row(s)</button>
            </form>
        @endif
    </section>

    @if ($validRows !== [])
        <section class="mb-6 overflow-hidden rounded-2xl border border-slate-200 bg-white">
            <h2 class="px-5 py-4 text-base font-semibold">Valid rows</h2>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                        <tr><th class="px-5 py-3">CSV row</th><th class="px-5 py-3">Employee ID</th><th class="px-5 py-3">Name</th><th class="px-5 py-3">Joining date</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($validRows as $row)
                            <tr>
                                <td class="px-5 py-3">{{ $row['line'] }}</td>
                                <td class="px-5 py-3 font-medium">{{ $row['employee']['employee_code'] }}</td>
                                <td class="px-5 py-3">{{ $row['employee']['full_name'] }}</td>
                                <td class="px-5 py-3">{{ $row['employee']['joining_date'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    @if ($rowErrors !== [])
        <section class="overflow-hidden rounded-2xl border border-amber-200 bg-white">
            <h2 class="px-5 py-4 text-base font-semibold">Rows needing correction</h2>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-amber-50 text-xs uppercase tracking-wide text-slate-600">
                        <tr><th class="px-5 py-3">CSV row</th><th class="px-5 py-3">Validation errors</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($rowErrors as $error)
                            <tr>
                                <td class="px-5 py-3 align-top">{{ $error['line'] }}</td>
                                <td class="px-5 py-3">
                                    <ul class="list-inside list-disc space-y-1">
                                        @foreach ($error['messages'] as $message)
                                            <li>{{ $message }}</li>
                                        @endforeach
                                    </ul>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
@endsection
