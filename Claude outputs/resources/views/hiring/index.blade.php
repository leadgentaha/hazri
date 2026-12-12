@extends('layouts.app')

@section('title', 'Hiring')
@section('heading', 'Hiring & recruitment budgets')

@section('content')
    <div class="space-y-8">
        @can('hiring.view')
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                <h2 class="text-lg font-semibold">Recruitment pipeline</h2>
                <p class="mt-1 text-sm text-slate-600">Candidate contact data is encrypted. CVs and supporting documents are private and audited on download.</p>

                @can('hiring.manage')
                    <form method="POST" action="{{ route('hiring.candidates.store') }}" class="mt-5 grid gap-3 rounded-xl bg-slate-50 p-4 md:grid-cols-3">
                        @csrf
                        <h3 class="font-medium md:col-span-3">Add candidate</h3>
                        <label class="text-sm font-medium text-slate-700">Full name<input name="full_name" maxlength="255" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                        <label class="text-sm font-medium text-slate-700">Branch
                            <select name="branch_id" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm"><option value="">Select branch</option>@foreach ($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach</select>
                        </label>
                        <label class="text-sm font-medium text-slate-700">Department
                            <select name="department_id" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"><option value="">Not assigned</option>@foreach ($departments as $department)<option value="{{ $department->id }}">{{ $department->branch->name }} · {{ $department->name }}</option>@endforeach</select>
                        </label>
                        <label class="text-sm font-medium text-slate-700">Applied designation
                            <select name="designation_id" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm"><option value="">Select designation</option>@foreach ($designations as $designation)<option value="{{ $designation->id }}">{{ $designation->name }}</option>@endforeach</select>
                        </label>
                        @can('hiring.sensitive.view')
                            <label class="text-sm font-medium text-slate-700">Email<input type="email" name="email" maxlength="255" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                            <label class="text-sm font-medium text-slate-700">Phone<input name="phone" maxlength="32" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                        @endcan
                        <label class="text-sm font-medium text-slate-700">Application date<input type="date" name="applied_on" value="{{ today()->format('Y-m-d') }}" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                        <label class="text-sm font-medium text-slate-700">Source<input name="source" maxlength="100" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                        <label class="text-sm font-medium text-slate-700">Experience in years<input type="number" name="experience_years" min="0" max="99.99" step="0.01" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                        @can('hiring.sensitive.view')
                            <label class="text-sm font-medium text-slate-700">Expected salary (optional)<input type="number" name="expected_salary" min="0.01" max="999999999999.99" step="0.01" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                            <label class="text-sm font-medium text-slate-700">Currency code<input name="currency_code" minlength="3" maxlength="3" pattern="[A-Za-z]{3}" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                            <label class="text-sm font-medium text-slate-700 md:col-span-3">Private notes<textarea name="notes" maxlength="5000" rows="2" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></textarea></label>
                        @endcan
                        <div class="md:col-span-3"><button class="rounded-lg bg-hazri-800 px-4 py-2 text-sm font-medium text-white">Add to pipeline</button></div>
                    </form>
                @endcan

                <div class="mt-5 space-y-4">
                    @forelse ($candidates as $candidate)
                        <article class="rounded-xl border border-slate-200 p-4">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <h3 class="font-semibold">{{ $candidate->full_name }}</h3>
                                    <p class="text-sm text-slate-600">{{ $candidate->designation->name }} · {{ $candidate->branch->name }}{{ $candidate->department ? ' · '.$candidate->department->name : '' }}</p>
                                    <p class="mt-1 text-xs text-slate-500">Applied {{ $candidate->applied_on->format('M j, Y') }} · {{ $candidate->source ?: 'Source not recorded' }} · {{ ucfirst($candidate->status) }}</p>
                                    @if ($candidate->converted_employee_id)
                                        <a class="text-sm text-hazri-800 underline" href="{{ route('employees.show', $candidate->converted_employee_id) }}">Employee record created</a>
                                    @endif
                                    @if ($canViewSensitive)
                                        <p class="mt-2 text-sm">{{ $candidate->email ?: 'No email' }} · {{ $candidate->phone ?: 'No phone' }}</p>
                                        @if ($candidate->expected_salary)<p class="text-sm">Expected {{ $candidate->currency_code }} {{ number_format((float) $candidate->expected_salary, 2) }}</p>@endif
                                        @if ($candidate->notes)<p class="mt-1 whitespace-pre-line text-sm text-slate-600">{{ $candidate->notes }}</p>@endif
                                    @endif
                                </div>
                                @can('hiring.manage')
                                    @if (! $candidate->converted_employee_id)
                                        <form method="POST" action="{{ route('hiring.candidates.status', $candidate) }}" class="flex items-center gap-2">@csrf @method('PATCH')
                                            <label class="sr-only" for="candidate-status-{{ $candidate->id }}">Pipeline status</label>
                                            <select id="candidate-status-{{ $candidate->id }}" name="status" class="rounded-lg border-slate-300 text-sm">
                                                @foreach (['applied', 'screening', 'interview', 'offer', 'rejected', 'withdrawn'] as $status)<option value="{{ $status }}" @selected($candidate->status === $status)>{{ ucfirst($status) }}</option>@endforeach
                                            </select>
                                            <button class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-medium">Update</button>
                                        </form>
                                    @endif
                                @endcan
                            </div>

                            @if ($candidate->interviews->isNotEmpty())
                                <div class="mt-4 border-t border-slate-100 pt-3">
                                    <h4 class="text-sm font-medium">Interview stages</h4>
                                    <ul class="mt-2 space-y-1 text-sm text-slate-600">
                                        @foreach ($candidate->interviews as $interview)
                                            <li>{{ $interview->stage }} · {{ $interview->scheduled_at?->format('M j, Y H:i') ?? 'Unscheduled' }} · {{ ucfirst($interview->outcome ?? 'pending') }}{{ $interview->rating ? ' · Rating '.$interview->rating.'/5' : '' }}
                                                @if ($canViewSensitive && $interview->notes)<span class="block whitespace-pre-line text-xs">{{ $interview->notes }}</span>@endif
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                            @can('hiring.manage')
                                @if (! $candidate->converted_employee_id)
                                    <form method="POST" action="{{ route('hiring.candidates.interviews.store', $candidate) }}" class="mt-3 grid gap-2 rounded-lg bg-slate-50 p-3 sm:grid-cols-5">@csrf
                                        <input name="stage" maxlength="100" required placeholder="Interview stage" class="rounded border-slate-300 text-sm">
                                        <input type="datetime-local" name="scheduled_at" class="rounded border-slate-300 text-sm">
                                        <select name="outcome" class="rounded border-slate-300 text-sm"><option value="pending">Pending</option><option value="pass">Pass</option><option value="fail">Fail</option></select>
                                        <select name="rating" class="rounded border-slate-300 text-sm"><option value="">Rating</option>@foreach (range(1, 5) as $rating)<option value="{{ $rating }}">{{ $rating }}/5</option>@endforeach</select>
                                        @can('hiring.sensitive.view')<input name="notes" maxlength="5000" placeholder="Private interview notes" class="rounded border-slate-300 text-sm">@endcan
                                        <button class="rounded border border-slate-300 px-3 py-2 text-sm font-medium">Add interview</button>
                                    </form>
                                @endif
                            @endcan

                            @if ($canViewDocuments && $candidate->documents->isNotEmpty())
                                <ul class="mt-3 space-y-1 text-sm">
                                    @foreach ($candidate->documents as $document)
                                        <li><a class="text-hazri-800 underline" href="{{ route('hiring.candidates.documents.download', [$candidate, $document]) }}">{{ $document->original_name }}</a> · {{ $document->category }}</li>
                                    @endforeach
                                </ul>
                            @endif
                            @can('hiring.documents.manage')
                                @if (! $candidate->converted_employee_id)
                                    <form method="POST" enctype="multipart/form-data" action="{{ route('hiring.candidates.documents.store', $candidate) }}" class="mt-3 flex flex-wrap gap-2">@csrf
                                        <input name="category" maxlength="64" required placeholder="CV / certificate" class="rounded border-slate-300 text-sm">
                                        <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" required class="text-sm">
                                        <button class="rounded border border-slate-300 px-3 py-2 text-sm font-medium">Upload private document</button>
                                    </form>
                                @endif
                            @endcan
                            @can('employees.create')
                                @can('hiring.sensitive.view')
                                    @if ($candidate->status === 'offer' && ! $candidate->converted_employee_id)
                                        <form method="POST" action="{{ route('hiring.candidates.convert', $candidate) }}" class="mt-3 grid gap-2 rounded-lg border border-hazri-100 p-3 sm:grid-cols-4">@csrf
                                            <input name="employee_code" maxlength="64" pattern="[A-Za-z0-9_-]+" required placeholder="New employee code" class="rounded border-slate-300 text-sm">
                                            <input type="date" name="joining_date" required class="rounded border-slate-300 text-sm">
                                            <input name="employment_type" maxlength="64" required placeholder="Employment type" class="rounded border-slate-300 text-sm">
                                            <button class="rounded bg-hazri-800 px-3 py-2 text-sm font-medium text-white">Hire and create employee</button>
                                        </form>
                                    @endif
                                @endcan
                            @endcan
                        </article>
                    @empty
                        <p class="py-4 text-sm text-slate-500">No candidates in your permitted branches.</p>
                    @endforelse
                </div>
                @if ($candidates){{ $candidates->links() }}@endif
            </section>
        @endcan

        @can('hiring-budget.view')
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                <h2 class="text-lg font-semibold">Hiring budgets</h2>
                <p class="mt-1 text-sm text-amber-800">Budget utilization is reported from approved entries. No automatic budget cap or financial policy is assumed.</p>
                @can('hiring-budget.manage')
                    <form method="POST" action="{{ route('hiring.budgets.store') }}" class="mt-4 grid gap-3 rounded-xl bg-slate-50 p-4 md:grid-cols-4">@csrf
                        <label class="text-sm font-medium">Branch<select name="branch_id" required class="mt-1 block w-full rounded border-slate-300 text-sm">@foreach ($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach</select></label>
                        <label class="text-sm font-medium">Department<select name="department_id" class="mt-1 block w-full rounded border-slate-300 text-sm"><option value="">Any department</option>@foreach ($departments as $department)<option value="{{ $department->id }}">{{ $department->branch->name }} · {{ $department->name }}</option>@endforeach</select></label>
                        <label class="text-sm font-medium">Role/designation<select name="designation_id" class="mt-1 block w-full rounded border-slate-300 text-sm"><option value="">Any designation</option>@foreach ($designations as $designation)<option value="{{ $designation->id }}">{{ $designation->name }}</option>@endforeach</select></label>
                        <label class="text-sm font-medium">Currency<input name="currency_code" minlength="3" maxlength="3" pattern="[A-Za-z]{3}" required class="mt-1 block w-full rounded border-slate-300 text-sm"></label>
                        <label class="text-sm font-medium">Period starts<input type="date" name="period_starts_on" required class="mt-1 block w-full rounded border-slate-300 text-sm"></label>
                        <label class="text-sm font-medium">Period ends<input type="date" name="period_ends_on" required class="mt-1 block w-full rounded border-slate-300 text-sm"></label>
                        <label class="text-sm font-medium">Requested budget<input type="number" name="requested_amount" min="0.01" step="0.01" required class="mt-1 block w-full rounded border-slate-300 text-sm"></label>
                        <label class="text-sm font-medium">Notes<input name="notes" maxlength="2000" class="mt-1 block w-full rounded border-slate-300 text-sm"></label>
                        <div class="md:col-span-4"><button class="rounded-lg bg-hazri-800 px-4 py-2 text-sm font-medium text-white">Submit budget</button></div>
                    </form>
                @endcan
                <div class="mt-5 space-y-4">
                    @forelse ($budgets as $budget)
                        @php
                            $committedAmount = $budget->expenses->where('status', 'approved')->where('entry_type', 'committed')->sum('amount');
                            $actualAmount = $budget->expenses->where('status', 'approved')->where('entry_type', 'actual')->sum('amount');
                        @endphp
                        <article class="rounded-xl border border-slate-200 p-4">
                            <div class="flex flex-wrap justify-between gap-3">
                                <div>
                                    <h3 class="font-medium">{{ $budget->branch->name }}{{ $budget->department ? ' · '.$budget->department->name : '' }}{{ $budget->designation ? ' · '.$budget->designation->name : '' }}</h3>
                                    <p class="text-sm text-slate-600">{{ $budget->period_starts_on->format('M j, Y') }} – {{ $budget->period_ends_on->format('M j, Y') }} · {{ ucfirst($budget->status) }}</p>
                                    <p class="mt-1 text-sm">{{ $budget->currency_code }} {{ number_format((float) ($budget->approved_amount ?? $budget->requested_amount), 2) }} budget · {{ number_format((float) $committedAmount, 2) }} committed · {{ number_format((float) $actualAmount, 2) }} actual</p>
                                    @if ($budget->notes)<p class="mt-1 whitespace-pre-line text-sm text-slate-600">{{ $budget->notes }}</p>@endif
                                </div>
                                @can('hiring-budget.approve')
                                    @if ($budget->status === 'pending')
                                        <form method="POST" action="{{ route('hiring.budgets.decision', $budget) }}" class="flex flex-wrap items-center gap-2">@csrf
                                            <input type="number" name="approved_amount" min="0.01" max="{{ $budget->requested_amount }}" step="0.01" placeholder="Approved amount" class="w-36 rounded border-slate-300 text-xs">
                                            <button name="decision" value="approved" class="rounded bg-emerald-700 px-2 py-1 text-xs font-medium text-white">Approve</button>
                                            <button name="decision" value="rejected" class="rounded bg-rose-700 px-2 py-1 text-xs font-medium text-white">Reject</button>
                                        </form>
                                    @endif
                                @endcan
                            </div>
                            @can('hiring-budget.manage')
                                @if ($budget->status === 'approved')
                                    <form method="POST" action="{{ route('hiring.budgets.expenses.store', $budget) }}" class="mt-3 grid gap-2 sm:grid-cols-5">@csrf
                                        <select name="entry_type" class="rounded border-slate-300 text-sm"><option value="committed">Committed</option><option value="actual">Actual spend</option></select>
                                        <input name="category" maxlength="100" required placeholder="Expense category" class="rounded border-slate-300 text-sm">
                                        <input type="number" name="amount" min="0.01" step="0.01" required placeholder="Amount" class="rounded border-slate-300 text-sm">
                                        <input type="date" name="incurred_on" min="{{ $budget->period_starts_on->format('Y-m-d') }}" max="{{ $budget->period_ends_on->format('Y-m-d') }}" required class="rounded border-slate-300 text-sm">
                                        <button class="rounded border border-slate-300 px-3 py-2 text-sm font-medium">Add budget entry</button>
                                    </form>
                                @endif
                            @endcan
                            @foreach ($budget->expenses as $expense)
                                <p class="mt-2 text-xs text-slate-600">{{ ucfirst($expense->entry_type) }} · {{ $expense->category }} · {{ $budget->currency_code }} {{ number_format((float) $expense->amount, 2) }} · {{ ucfirst($expense->status) }}</p>
                                @can('hiring-budget.approve')
                                    @if ($expense->status === 'pending')
                                        <form method="POST" action="{{ route('hiring.budgets.expenses.decision', [$budget, $expense]) }}" class="mt-1 flex gap-2">@csrf<button name="decision" value="approved" class="text-xs text-emerald-800 underline">Approve entry</button><button name="decision" value="rejected" class="text-xs text-rose-800 underline">Reject entry</button></form>
                                    @endif
                                @endcan
                            @endforeach
                        </article>
                    @empty
                        <p class="py-4 text-sm text-slate-500">No hiring budgets recorded.</p>
                    @endforelse
                </div>
                @if ($budgets){{ $budgets->links() }}@endif
            </section>
        @endcan
    </div>
@endsection
