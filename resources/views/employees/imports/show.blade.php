@extends('layouts.app')

@section('title', 'Employee import preview')
@section('heading', 'Employee import preview')

@section('content')
    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            @include('employees.partials.tabs', ['current' => 'import'])
            <a href="{{ route('employees.imports.create') }}" class="btn btn-quiet">← Start another import</a>
        </div>

        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                <ul class="list-inside list-disc space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section class="rounded-xl border border-rule bg-white p-5 sm:p-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h2 class="text-base font-semibold text-ink">Preview summary</h2>
                    <p class="mt-1 text-sm text-ink-soft">{{ $batch->valid_row_count }} valid row(s), {{ $batch->error_row_count }} row(s) with errors.</p>
                </div>
                <x-stamp :status="$batch->status" />
            </div>

            @if ($batch->status === 'completed')
                <p class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                    This batch was imported on {{ $batch->completed_at->format('M j, Y H:i') }}. It cannot be processed again.
                </p>
            @elseif ($batch->error_row_count > 0)
                <div class="mt-4">
                    <a href="{{ route('employees.imports.errors', $batch) }}" class="btn btn-quiet">Download row error report</a>
                </div>
            @endif

            @if ($batch->status === 'previewed' && $batch->valid_row_count > 0)
                <form method="POST" action="{{ route('employees.imports.commit', $batch) }}" class="mt-5"
                    data-confirm="Import the {{ $batch->valid_row_count }} valid row(s) shown in this preview? Rows with errors will be skipped."
                    data-confirm-title="Commit employee import" data-confirm-button="Import {{ $batch->valid_row_count }} row(s)">
                    @csrf
                    <button type="submit" class="btn btn-primary">Import {{ $batch->valid_row_count }} valid row(s)</button>
                </form>
            @endif
        </section>

        @if ($validRows !== [])
            <section class="overflow-hidden rounded-xl border border-rule bg-white">
                <h2 class="border-b border-rule px-5 py-3.5 text-base font-semibold text-ink">Valid rows</h2>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-rule text-left text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-ink-soft">
                            <tr>
                                <th class="px-5 py-2.5">CSV row</th>
                                <th class="px-5 py-2.5">Employee ID</th>
                                <th class="px-5 py-2.5">Name</th>
                                <th class="px-5 py-2.5">Joining date</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-rule">
                            @foreach ($validRows as $row)
                                <tr>
                                    <td class="px-5 py-3 tabular text-ink-soft">{{ $row['line'] }}</td>
                                    <td class="px-5 py-3 font-mono font-medium text-ink">{{ $row['employee']['employee_code'] }}</td>
                                    <td class="px-5 py-3 text-ink">{{ $row['employee']['full_name'] }}</td>
                                    <td class="px-5 py-3 tabular text-ink-soft">{{ $row['employee']['joining_date'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        @if ($rowErrors !== [])
            <section class="overflow-hidden rounded-xl border border-amber-300 bg-white">
                <h2 class="border-b border-amber-200 bg-amber-50 px-5 py-3.5 text-base font-semibold text-ink">Rows needing correction</h2>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-rule text-left text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-ink-soft">
                            <tr>
                                <th class="px-5 py-2.5">CSV row</th>
                                <th class="px-5 py-2.5">Validation errors</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-rule">
                            @foreach ($rowErrors as $error)
                                <tr>
                                    <td class="px-5 py-3 align-top tabular text-ink-soft">{{ $error['line'] }}</td>
                                    <td class="px-5 py-3 text-ink">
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
    </div>
@endsection
