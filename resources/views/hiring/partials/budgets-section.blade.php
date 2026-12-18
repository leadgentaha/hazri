@php
    $me = auth()->user();
    $canManageBudgets = $me->can('hiring-budget.manage');
    $canApproveBudgets = $me->can('hiring-budget.approve');
@endphp

<section aria-labelledby="budgets-heading" class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 id="budgets-heading" class="text-base font-bold text-ink">Hiring budgets</h2>
            <p class="text-xs text-ink-soft">Budget utilization is reported from approved entries. No automatic budget cap or financial policy is assumed.</p>
        </div>
        @if ($canManageBudgets && ($tab ?? 'overview') === 'overview')
            <button type="button" data-dialog-open="new-budget-drawer" class="btn btn-quiet">
                <svg aria-hidden="true" class="size-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2"><path d="M8 3v10M3 8h10"/></svg>
                Submit budget
            </button>
        @endif
    </div>

    <dl class="grid grid-cols-3 gap-3">
        @foreach ([
            ['label' => 'All budgets', 'value' => $budgetStats['total'], 'status' => null],
            ['label' => 'Pending approval', 'value' => $budgetStats['pending'], 'status' => 'pending'],
            ['label' => 'Approved', 'value' => $budgetStats['approved'], 'status' => 'approved'],
        ] as $stat)
            <div class="relative rounded-xl border border-rule bg-white px-4 py-3 hover:border-slate-300">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">
                    <a href="{{ route('hiring.index', array_filter(['tab' => $tab !== 'all' ? $tab : null, 'budget_status' => $stat['status']])) }}"
                        class="after:absolute after:inset-0 focus-visible:outline-none">{{ $stat['label'] }}</a>
                </dt>
                <dd class="mt-1 text-2xl font-bold tabular text-ink">{{ number_format($stat['value']) }}</dd>
            </div>
        @endforeach
    </dl>

    @if ($budgets->isEmpty())
        <div class="rounded-xl border border-rule bg-white px-6 py-10 text-center">
            <p class="font-semibold text-ink">No hiring budgets recorded.</p>
            <p class="mt-1 text-sm text-ink-soft">Submit a hiring budget to track recruitment commitments and actual spend.</p>
            @if ($canManageBudgets && ($tab ?? 'overview') === 'overview')
                <button type="button" data-dialog-open="new-budget-drawer" class="btn btn-primary mt-4">Submit budget</button>
            @endif
        </div>
    @else
        <div class="space-y-4">
            @foreach ($budgets as $budget)
                @php
                    $committedAmount = (float) $budget->expenses->where('status', 'approved')->where('entry_type', 'committed')->sum('amount');
                    $actualAmount = (float) $budget->expenses->where('status', 'approved')->where('entry_type', 'actual')->sum('amount');
                    $capAmount = (float) ($budget->approved_amount ?? $budget->requested_amount);
                    $usedPct = $capAmount > 0 ? min(100, round((($committedAmount + $actualAmount) / $capAmount) * 100)) : 0;
                @endphp
                <article class="rounded-xl border border-rule bg-white p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="font-semibold text-ink">
                                    {{ $budget->branch->name }}{{ $budget->department ? ' · '.$budget->department->name : '' }}{{ $budget->designation ? ' · '.$budget->designation->name : '' }}
                                </h3>
                                <x-stamp :status="$budget->status" />
                            </div>
                            <p class="text-xs text-ink-soft">{{ $budget->period_starts_on->format('M j, Y') }} – {{ $budget->period_ends_on->format('M j, Y') }}</p>
                            <p class="text-sm font-medium tabular text-ink">
                                {{ $budget->currency_code }} {{ number_format($capAmount, 2) }} budget · {{ number_format($committedAmount, 2) }} committed · {{ number_format($actualAmount, 2) }} actual
                            </p>
                            @if ($budget->notes)
                                <p class="whitespace-pre-line text-xs text-ink-soft">{{ $budget->notes }}</p>
                            @endif
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            @if ($canApproveBudgets && $budget->status === 'pending')
                                <form method="POST" action="{{ route('hiring.budgets.decision', $budget) }}" class="flex flex-wrap items-center gap-2">
                                    @csrf
                                    <label class="sr-only" for="approved-amount-{{ $budget->id }}">Approved amount</label>
                                    <input id="approved-amount-{{ $budget->id }}" type="number" name="approved_amount" min="0.01" max="{{ $budget->requested_amount }}" step="0.01"
                                        value="{{ $budget->requested_amount }}" placeholder="Approved amount" class="w-32 rounded-lg border-slate-300 text-xs">
                                    <button name="decision" value="approved" class="btn btn-primary px-3 py-1.5 text-xs">Approve</button>
                                    <button name="decision" value="rejected" class="btn btn-danger px-3 py-1.5 text-xs">Reject</button>
                                </form>
                            @endif
                            @if ($canManageBudgets && $budget->status === 'approved')
                                <button type="button"
                                    data-budget-expense-open
                                    data-budget-action="{{ route('hiring.budgets.expenses.store', $budget) }}"
                                    data-budget-title="{{ $budget->branch->name }}{{ $budget->department ? ' · '.$budget->department->name : '' }}"
                                    data-budget-min="{{ $budget->period_starts_on->format('Y-m-d') }}"
                                    data-budget-max="{{ $budget->period_ends_on->format('Y-m-d') }}"
                                    class="btn btn-quiet px-3 py-1.5 text-xs">
                                    + Add expense
                                </button>
                            @endif
                        </div>
                    </div>

                    @if ($budget->status === 'approved')
                        <div class="mt-3">
                            <div class="h-1.5 w-full overflow-hidden rounded-full bg-slate-100">
                                <div class="h-full rounded-full bg-hazri-700" style="width: {{ $usedPct }}%"></div>
                            </div>
                        </div>
                    @endif

                    @if ($budget->expenses->isNotEmpty())
                        <div class="mt-4 overflow-hidden rounded-lg border border-rule">
                            <table class="w-full text-xs">
                                <thead class="border-b border-rule bg-slate-50 text-left font-semibold uppercase tracking-wide text-ink-soft">
                                    <tr>
                                        <th class="px-3 py-2">Type</th>
                                        <th class="px-3 py-2">Category</th>
                                        <th class="px-3 py-2">Date</th>
                                        <th class="px-3 py-2 text-right">Amount</th>
                                        <th class="px-3 py-2">Status</th>
                                        @if ($canApproveBudgets)
                                            <th class="px-3 py-2 text-right"><span class="sr-only">Decision</span></th>
                                        @endif
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-rule">
                                    @foreach ($budget->expenses as $expense)
                                        <tr>
                                            <td class="px-3 py-2 font-medium text-ink">{{ ucfirst($expense->entry_type) }}</td>
                                            <td class="px-3 py-2 text-ink">{{ $expense->category }}</td>
                                            <td class="px-3 py-2 text-ink-soft">{{ $expense->incurred_on->format('M j, Y') }}</td>
                                            <td class="px-3 py-2 text-right font-medium tabular text-ink">{{ $budget->currency_code }} {{ number_format((float) $expense->amount, 2) }}</td>
                                            <td class="px-3 py-2"><x-stamp :status="$expense->status" /></td>
                                            @if ($canApproveBudgets)
                                                <td class="px-3 py-2 text-right">
                                                    @if ($expense->status === 'pending')
                                                        <form method="POST" action="{{ route('hiring.budgets.expenses.decision', [$budget, $expense]) }}" class="inline-flex gap-2">
                                                            @csrf
                                                            <button name="decision" value="approved" class="font-semibold text-hazri-800 underline">Approve</button>
                                                            <button name="decision" value="rejected" class="font-semibold text-rose-700 underline">Reject</button>
                                                        </form>
                                                    @endif
                                                </td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </article>
            @endforeach
        </div>
        {{ $budgets->links() }}
    @endif
</section>
