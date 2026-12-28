@php($days = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.'))
<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-rule pb-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-ink-soft">{{ $employee->employee_code }} · {{ $employee->branch?->name }}</p>
            <h3 class="mt-0.5 text-lg font-bold text-ink">{{ $employee->full_name }}</h3>
            <p class="text-xs text-ink-soft">
                {{ $employee->designation?->name ?? 'No designation' }}{{ $employee->department ? ' · '.$employee->department->name : '' }}
                · Period: {{ $start->format('j M Y') }} – {{ $end->format('j M Y') }}
            </p>
        </div>
        @if (auth()->user()->can('employees.view'))
            <a href="{{ route('employees.show', $employee) }}" class="btn btn-quiet px-3 py-1.5 text-xs">Open employee profile</a>
        @endif
    </div>

    {{-- Selected period summary --}}
    <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
        <div class="rounded-xl border border-rule bg-slate-50 px-3 py-2.5">
            <dt class="text-[0.7rem] font-semibold uppercase tracking-wide text-ink-soft">Worked</dt>
            <dd class="mt-0.5 text-xl font-bold tabular">{{ $outcome['worked_days'] }}</dd>
        </div>
        <div class="rounded-xl border border-rule bg-slate-50 px-3 py-2.5">
            <dt class="text-[0.7rem] font-semibold uppercase tracking-wide text-ink-soft">Off days</dt>
            <dd class="mt-0.5 text-xl font-bold tabular">{{ $outcome['off_days'] }} <span class="text-xs font-normal text-ink-soft">/ {{ $days($policy->allowed_off_days_per_month) }}</span></dd>
        </div>
        <div class="rounded-xl border border-rule bg-slate-50 px-3 py-2.5">
            <dt class="text-[0.7rem] font-semibold uppercase tracking-wide text-ink-soft">Late</dt>
            <dd class="mt-0.5 text-xl font-bold tabular">{{ $outcome['late_count'] }} <span class="text-xs font-normal text-ink-soft">({{ $outcome['late_minutes'] }}m)</span></dd>
        </div>
        <div class="rounded-xl border border-rule bg-slate-50 px-3 py-2.5">
            <dt class="text-[0.7rem] font-semibold uppercase tracking-wide text-ink-soft">Unreviewed</dt>
            <dd class="mt-0.5 text-xl font-bold tabular {{ $outcome['unreviewed_records'] > 0 ? 'text-amber-700' : '' }}">{{ $outcome['unreviewed_records'] }}</dd>
        </div>
    </dl>

    {{-- Past 6 months comparison --}}
    <section>
        <h4 class="text-sm font-semibold text-ink">Ongoing &amp; past months (last 6 months)</h4>
        <div class="mt-2 overflow-hidden rounded-xl border border-rule">
            <table class="w-full text-left text-xs">
                <thead class="border-b border-rule bg-slate-50 font-semibold uppercase tracking-wide text-ink-soft">
                    <tr>
                        <th class="px-3 py-2">Month</th>
                        <th class="px-3 py-2 text-right">Records</th>
                        <th class="px-3 py-2 text-right">Present</th>
                        <th class="px-3 py-2 text-right">Late</th>
                        <th class="px-3 py-2 text-right">Leave</th>
                        <th class="px-3 py-2 text-right">Absent</th>
                        <th class="px-3 py-2 text-right">Rate</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-rule">
                    @foreach ($monthlyHistory as $row)
                        <tr class="{{ $row['month'] === $month ? 'bg-hazri-50/60 font-medium' : '' }}">
                            <td class="px-3 py-2">
                                {{ $row['label'] }}
                                @if ($row['is_current'])
                                    <span class="ml-1 rounded bg-hazri-100 px-1.5 py-0.5 text-[0.65rem] font-semibold text-hazri-800">Current</span>
                                @endif
                            </td>
                            <td class="px-3 py-2 text-right tabular">{{ $row['total'] }}</td>
                            <td class="px-3 py-2 text-right tabular">{{ $row['present'] }}</td>
                            <td class="px-3 py-2 text-right tabular">{{ $row['late'] }}</td>
                            <td class="px-3 py-2 text-right tabular">{{ $row['leave'] }}</td>
                            <td class="px-3 py-2 text-right tabular">{{ $row['absent'] }}</td>
                            <td class="px-3 py-2 text-right tabular">{{ $row['total'] > 0 ? $row['rate'].'%' : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    {{-- Daily records for the selected period --}}
    <section>
        <h4 class="text-sm font-semibold text-ink">Daily log ({{ $periodRecords->count() }} records)</h4>
        @if ($periodRecords->isEmpty())
            <p class="mt-2 rounded-xl border border-rule bg-slate-50 px-4 py-6 text-center text-xs text-ink-soft">No attendance records in this period.</p>
        @else
            <div class="mt-2 overflow-hidden rounded-xl border border-rule">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-rule bg-slate-50 font-semibold uppercase tracking-wide text-ink-soft">
                        <tr>
                            <th class="px-3 py-2">Date</th>
                            <th class="px-3 py-2">Status</th>
                            <th class="px-3 py-2">Times</th>
                            <th class="px-3 py-2">State</th>
                            <th class="px-3 py-2 text-right"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-rule">
                        @foreach ($periodRecords as $record)
                            @php($editable = $canUpdate && (auth()->user()->hasRole('super-admin') || in_array($record->workflow_state, ['entered', 'returned'], true)))
                            <tr>
                                <td class="whitespace-nowrap px-3 py-2 font-medium">{{ $record->work_date->format('D, j M') }}</td>
                                <td class="px-3 py-2">{{ $record->statusOption?->label ?? '—' }}</td>
                                <td class="whitespace-nowrap px-3 py-2 tabular text-ink-soft">{{ $record->check_in ? substr($record->check_in, 0, 5) : '—' }} / {{ $record->check_out ? substr($record->check_out, 0, 5) : '—' }}</td>
                                <td class="px-3 py-2"><x-stamp :status="$record->workflow_state" /></td>
                                <td class="whitespace-nowrap px-3 py-2 text-right">
                                    @if ($editable)
                                        <button type="button" class="font-semibold text-hazri-800 hover:underline"
                                            data-adjust-open
                                            data-action="{{ route('attendance.update', $record) }}"
                                            data-subtitle="{{ $employee->full_name }} · {{ $record->work_date->format('j M Y') }}"
                                            data-branch="{{ $employee->branch_id }}"
                                            data-status="{{ $record->status_option_id }}"
                                            data-in="{{ $record->check_in ? substr($record->check_in, 0, 5) : '' }}"
                                            data-out="{{ $record->check_out ? substr($record->check_out, 0, 5) : '' }}"
                                            data-note="{{ $record->note ?? '' }}">Adjust</button>
                                        <span class="mx-1 text-slate-300">·</span>
                                    @endif
                                    <a href="{{ route('attendance.show', $record) }}" class="text-ink-soft hover:text-ink hover:underline">Open</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
