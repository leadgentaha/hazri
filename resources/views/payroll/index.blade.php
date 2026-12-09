@extends('layouts.app')

@section('title', 'Payroll')
@section('heading', 'Payroll ledger')

@section('content')
    <div class="space-y-6">
        @if (session('status'))
            <div role="status" class="rounded-lg border border-teal-200 bg-teal-50 px-4 py-3 text-sm text-teal-900">{{ session('status') }}</div>
        @endif
        <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm leading-6 text-amber-950">
            <strong>Manual payroll ledger:</strong> amounts are entered by authorized staff. Totals only add the entered components.
            No salary-frequency, attendance, leave, advance, tax, statutory, or overtime rules are inferred or calculated.
            Verify local policy and the inputs before approval and finalization.
        </div>
        @if ($errors->any())
            <div role="alert" class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                <ul class="list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        @if (auth()->user()->can('payroll.create') && auth()->user()->can('employees.salary.view'))
            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="font-semibold">Create a draft period</h2>
                <form method="POST" action="{{ route('payroll.runs.store') }}" class="mt-4 grid gap-4 sm:grid-cols-4">
                    @csrf
                    <label class="text-sm font-medium">Branch
                        <select name="branch_id" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            @foreach ($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach
                        </select>
                    </label>
                    <label class="text-sm font-medium">Period starts
                        <input type="date" name="period_starts_on" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                    </label>
                    <label class="text-sm font-medium">Period ends
                        <input type="date" name="period_ends_on" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                    </label>
                    <div class="flex items-end"><button class="rounded-lg bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800">Create draft</button></div>
                </form>
            </section>
        @endif

        @forelse ($runs as $run)
            <section class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div>
                    <h2 class="font-semibold">{{ $run->branch->name }} · {{ $run->period_starts_on->format('M j, Y') }} – {{ $run->period_ends_on->format('M j, Y') }}</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ $run->items_count }} employee(s) · Status: <span class="font-semibold capitalize">{{ $run->status }}</span></p>
                </div>
                <a href="{{ route('payroll.runs.show', $run) }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-teal-800 hover:bg-teal-50">Open payroll period</a>
            </section>
        @empty
            <p class="rounded-xl border border-slate-200 bg-white p-6 text-sm text-slate-600">No payroll periods have been created.</p>
        @endforelse
        {{ $runs->links() }}
    </div>
@endsection
