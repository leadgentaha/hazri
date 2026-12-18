<div class="flex h-full flex-col" data-employee-drawer-content data-employee-id="{{ $employee->id }}">
    <header class="flex items-start justify-between gap-3 border-b border-rule px-5 py-4">
        <div class="flex min-w-0 items-center gap-3.5">
            @if ($canViewPhoto && $employee->photo_path)
                <img src="{{ route('employees.photo.show', $employee) }}" alt="Photo of {{ $employee->full_name }}" class="size-12 shrink-0 rounded-lg border border-rule object-cover">
            @else
                <div class="flex size-12 shrink-0 items-center justify-center rounded-lg border border-rule bg-hazri-50 text-sm font-bold text-hazri-800">
                    {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($employee->full_name, 0, 2)) }}
                </div>
            @endif
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-mono text-xs font-semibold text-hazri-800">{{ $employee->employee_code }}</span>
                    <x-stamp :status="$employee->status" />
                    @if ($employee->archived_at)
                        <x-stamp status="archived" />
                    @endif
                </div>
                <h2 id="employee-drawer-title" class="mt-0.5 truncate text-lg font-bold text-ink">{{ $employee->full_name }}</h2>
                <p class="truncate text-xs text-ink-soft">{{ $employee->designation->name }} · {{ $employee->branch->name }}</p>
            </div>
        </div>
        <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">
            <svg aria-hidden="true" class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg>
        </button>
    </header>

    <div role="tablist" aria-label="Employee details" class="flex gap-1 overflow-x-auto border-b border-rule px-5 pt-2">
        @foreach ([
            'overview' => 'Overview',
            'contact' => 'Contact',
            'compensation' => 'Pay & Bank',
            'documents' => 'Documents',
            'activity' => 'Activity',
        ] as $tabKey => $tabLabel)
            <button type="button" role="tab" data-drawer-tab="{{ $tabKey }}" aria-selected="{{ $tabKey === 'overview' ? 'true' : 'false' }}"
                class="-mb-px whitespace-nowrap border-b-2 px-3 pb-2.5 pt-1 text-xs font-semibold {{ $tabKey === 'overview' ? 'border-hazri-700 text-ink' : 'border-transparent text-ink-soft hover:text-ink' }}">
                {{ $tabLabel }}
            </button>
        @endforeach
    </div>

    <div class="flex-1 overflow-y-auto px-5 py-5 text-sm">
        {{-- Overview --}}
        <div role="tabpanel" data-drawer-panel="overview" class="space-y-5">
            <dl class="divide-y divide-rule rounded-xl border border-rule">
                <div class="flex justify-between gap-4 px-4 py-2.5"><dt class="text-ink-soft">Employee ID</dt><dd class="font-mono font-medium text-ink">{{ $employee->employee_code }}</dd></div>
                <div class="flex justify-between gap-4 px-4 py-2.5"><dt class="text-ink-soft">Branch</dt><dd class="text-right font-medium text-ink">{{ $employee->branch->name }} ({{ $employee->branch->code }})</dd></div>
                <div class="flex justify-between gap-4 px-4 py-2.5"><dt class="text-ink-soft">Department</dt><dd class="text-right font-medium text-ink">{{ $employee->department?->name ?? 'Not assigned' }}</dd></div>
                <div class="flex justify-between gap-4 px-4 py-2.5"><dt class="text-ink-soft">Designation</dt><dd class="text-right font-medium text-ink">{{ $employee->designation->name }}</dd></div>
                <div class="flex justify-between gap-4 px-4 py-2.5"><dt class="text-ink-soft">Employment type</dt><dd class="text-right font-medium text-ink">{{ $employee->employment_type }}</dd></div>
                <div class="flex justify-between gap-4 px-4 py-2.5"><dt class="text-ink-soft">Joining date</dt><dd class="text-right font-medium text-ink">{{ $employee->joining_date?->format('j M Y') ?? '—' }}</dd></div>
                <div class="flex justify-between gap-4 px-4 py-2.5"><dt class="text-ink-soft">Reporting manager</dt><dd class="text-right font-medium text-ink">{{ $employee->reportingManager?->full_name ?? 'Not assigned' }}</dd></div>
                @if ($canManageLinkedAccount)
                    <div class="flex justify-between gap-4 px-4 py-2.5">
                        <dt class="text-ink-soft">Linked account</dt>
                        <dd class="text-right font-medium text-ink">
                            @if ($employee->user)
                                {{ $employee->user->name }} ({{ $employee->user->email }})
                            @else
                                Not linked
                            @endif
                        </dd>
                    </div>
                @endif
            </dl>
            @if ($employee->archived_at)
                <p class="rounded-lg border border-rule bg-paper px-3.5 py-2.5 text-xs text-ink-soft">
                    Archived {{ $employee->archived_at->format('j M Y, g:i A') }}. Historical records are preserved.
                </p>
            @endif
        </div>

        {{-- Contact & Emergency --}}
        <div role="tabpanel" data-drawer-panel="contact" hidden class="space-y-5">
            @if ($canViewSensitive)
                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Personal contact</h3>
                    <dl class="mt-2 divide-y divide-rule rounded-xl border border-rule">
                        <div class="flex justify-between gap-4 px-4 py-2.5"><dt class="text-ink-soft">Email</dt><dd class="break-all text-right font-medium text-ink">{{ $employee->email ?? 'Not provided' }}</dd></div>
                        <div class="flex justify-between gap-4 px-4 py-2.5"><dt class="text-ink-soft">Phone</dt><dd class="text-right font-medium text-ink">{{ $employee->phone ?? 'Not provided' }}</dd></div>
                        <div class="flex justify-between gap-4 px-4 py-2.5"><dt class="text-ink-soft">Address</dt><dd class="max-w-xs text-right font-medium text-ink">{{ $employee->address ?? 'Not provided' }}</dd></div>
                    </dl>
                </div>
                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Emergency contact</h3>
                    <dl class="mt-2 divide-y divide-rule rounded-xl border border-rule">
                        <div class="flex justify-between gap-4 px-4 py-2.5"><dt class="text-ink-soft">Contact name</dt><dd class="text-right font-medium text-ink">{{ $employee->emergency_contact_name ?? 'Not provided' }}</dd></div>
                        <div class="flex justify-between gap-4 px-4 py-2.5"><dt class="text-ink-soft">Contact phone</dt><dd class="text-right font-medium text-ink">{{ $employee->emergency_contact_phone ?? 'Not provided' }}</dd></div>
                    </dl>
                </div>
            @else
                <div class="rounded-xl border border-rule bg-paper px-4 py-4 text-sm text-ink-soft">
                    Personal contact and emergency details are restricted. Access to these fields requires separate permission.
                </div>
            @endif
        </div>

        {{-- Compensation & Bank --}}
        <div role="tabpanel" data-drawer-panel="compensation" hidden class="space-y-5">
            <div>
                <h3 class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Compensation</h3>
                @if ($canViewSalary)
                    @forelse ($compensationRecords as $record)
                        @php
                            $allowancesSum = collect($record->allowances ?? [])->sum(fn ($amount) => (float) $amount);
                        @endphp
                        <div class="mt-2 rounded-xl border border-rule p-3.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-semibold tabular text-ink">{{ $record->currency_code }} {{ number_format((float) $record->basic_salary + $allowancesSum, 2) }}</span>
                                <span class="text-xs text-ink-soft">From {{ $record->effective_from->format('j M Y') }}</span>
                            </div>
                            <p class="mt-1 text-xs text-ink-soft">
                                Basic {{ number_format((float) $record->basic_salary, 2) }}
                                · Allowances {{ number_format($allowancesSum, 2) }}
                            </p>
                        </div>
                    @empty
                        <p class="mt-2 rounded-xl border border-rule px-4 py-3 text-xs text-ink-soft">No compensation records on file.</p>
                    @endforelse
                @else
                    <p class="mt-2 rounded-xl border border-rule bg-paper px-4 py-3 text-xs text-ink-soft">Salary details require separate permission.</p>
                @endif
            </div>

            <div>
                <h3 class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Bank details</h3>
                @if ($canViewBank)
                    @forelse ($bankDetails as $bank)
                        <div class="mt-2 rounded-xl border border-rule p-3.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-semibold text-ink">{{ $bank->bank_name }}</span>
                                <span class="text-xs text-ink-soft">From {{ $bank->effective_from->format('j M Y') }}</span>
                            </div>
                            <p class="mt-1 text-xs text-ink-soft">
                                {{ $bank->account_holder }} · <span class="font-mono">{{ $bank->account_number }}</span>
                            </p>
                        </div>
                    @empty
                        <p class="mt-2 rounded-xl border border-rule px-4 py-3 text-xs text-ink-soft">No bank details on file.</p>
                    @endforelse
                @else
                    <p class="mt-2 rounded-xl border border-rule bg-paper px-4 py-3 text-xs text-ink-soft">Bank details require separate permission.</p>
                @endif
            </div>
        </div>

        {{-- Documents --}}
        <div role="tabpanel" data-drawer-panel="documents" hidden class="space-y-3">
            @if ($canViewDocuments)
                @forelse ($documents as $doc)
                    <div class="flex items-center justify-between gap-3 rounded-xl border border-rule px-4 py-3">
                        <div class="min-w-0">
                            <p class="truncate font-medium text-ink">{{ $doc->title }}</p>
                            <p class="mt-0.5 text-xs text-ink-soft">{{ $doc->category ?? 'Document' }} · {{ $doc->created_at->format('j M Y') }}</p>
                        </div>
                        <a href="{{ route('employees.documents.download', [$employee, $doc]) }}" class="btn btn-quiet shrink-0 text-xs">Download</a>
                    </div>
                @empty
                    <p class="rounded-xl border border-rule px-4 py-4 text-xs text-ink-soft">No active documents uploaded.</p>
                @endforelse
            @else
                <div class="rounded-xl border border-rule bg-paper px-4 py-4 text-xs text-ink-soft">
                    Employee documents require separate permission.
                </div>
            @endif
        </div>

        {{-- Activity & Summary --}}
        <div role="tabpanel" data-drawer-panel="activity" hidden class="space-y-5">
            <dl class="grid grid-cols-3 gap-2.5 text-center">
                <div class="rounded-xl border border-rule px-3 py-2.5">
                    <dt class="text-[11px] font-semibold uppercase tracking-wide text-ink-soft">Leaves</dt>
                    <dd class="mt-1 text-lg font-bold tabular">{{ $leaveSummary['count'] }}</dd>
                </div>
                <div class="rounded-xl border border-rule px-3 py-2.5">
                    <dt class="text-[11px] font-semibold uppercase tracking-wide text-ink-soft">Advances</dt>
                    <dd class="mt-1 text-lg font-bold tabular">{{ $advanceSummary['count'] }}</dd>
                </div>
                <div class="rounded-xl border border-rule px-3 py-2.5">
                    <dt class="text-[11px] font-semibold uppercase tracking-wide text-ink-soft">Letters</dt>
                    <dd class="mt-1 text-lg font-bold tabular">{{ $letterSummary['count'] }}</dd>
                </div>
            </dl>

            @if ($letterSummary['recent']->isNotEmpty())
                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Recent HR letters</h3>
                    <ul class="mt-2 divide-y divide-rule rounded-xl border border-rule">
                        @foreach ($letterSummary['recent'] as $letter)
                            <li class="flex items-center justify-between gap-3 px-3.5 py-2.5 text-xs">
                                <span class="truncate font-medium text-ink">{{ $letter->title }} <span class="font-mono text-ink-soft">({{ $letter->document_number }})</span></span>
                                <x-stamp :status="$letter->status" />
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($canViewHistory && $history->isNotEmpty())
                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Employment timeline</h3>
                    <ul class="mt-2 divide-y divide-rule rounded-xl border border-rule">
                        @foreach ($history as $event)
                            <li class="flex items-center justify-between gap-3 px-3.5 py-2.5 text-xs">
                                <span class="font-medium text-ink">{{ ucfirst(str_replace('_', ' ', $event->event_type)) }}</span>
                                <span class="text-ink-soft">{{ $event->effective_date?->format('j M Y') }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </div>

    <footer class="flex flex-wrap items-center justify-between gap-2 border-t border-rule px-5 py-3.5">
        <div class="flex flex-wrap items-center gap-2">
            @if (! $employee->archived_at)
                @can('employees.update')
                    <a href="{{ route('employees.edit', $employee) }}" class="btn btn-quiet">Edit</a>
                @endcan
                @can('employees.archive')
                    <form method="POST" action="{{ route('employees.archive', $employee) }}"
                        data-confirm="Archive {{ $employee->full_name }}? Historical records will be preserved."
                        data-confirm-title="Archive employee" data-confirm-button="Archive" data-confirm-tone="danger">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="btn btn-danger">Archive</button>
                    </form>
                @endcan
            @else
                @can('employees.archive')
                    <form method="POST" action="{{ route('employees.restore', $employee) }}">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="btn btn-quiet">Restore</button>
                    </form>
                    @if ($canDeleteSafely)
                        <form method="POST" action="{{ route('employees.destroy', $employee) }}"
                            data-confirm="Permanently delete {{ $employee->full_name }}? This cannot be undone."
                            data-confirm-title="Delete employee" data-confirm-button="Delete permanently" data-confirm-tone="danger">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger">Delete</button>
                        </form>
                    @endif
                @endcan
            @endif
            @can('employees.print')
                <a href="{{ route('employees.print', $employee) }}" target="_blank" rel="noopener" class="btn btn-quiet">Print</a>
            @endcan
        </div>
        <a href="{{ route('employees.show', $employee) }}" class="btn btn-primary">Open full profile →</a>
    </footer>
</div>
