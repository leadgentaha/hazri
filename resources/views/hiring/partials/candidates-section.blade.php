@php
    $me = auth()->user();
    $canManage = $me->can('hiring.manage');
    $stages = \App\Models\Candidate::STAGES;
    $activeFilters = collect($filters)->except('sort')->filter(fn ($value) => $value !== null && $value !== '');
    $branchNames = $branches->pluck('name', 'id');
    $departmentNames = $departments->pluck('name', 'id');
    $designationNames = $designations->pluck('name', 'id');
@endphp

<section aria-labelledby="candidates-heading" class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 id="candidates-heading" class="text-base font-bold text-ink">Recruitment pipeline</h2>
            <p class="text-xs text-ink-soft">Candidate contact details are encrypted. CVs and supporting files are private and audited on download.</p>
        </div>
    </div>

    <dl class="grid grid-cols-2 gap-3 md:grid-cols-4">
        @foreach ([
            ['label' => 'All candidates', 'value' => $candidateStats['total'], 'href' => route('hiring.index', array_filter(['tab' => $tab !== 'all' ? $tab : null]))],
            ['label' => 'Active pipeline', 'value' => $candidateStats['active'], 'href' => route('hiring.index', array_filter(['tab' => $tab !== 'all' ? $tab : null, 'status' => 'active']))],
            ['label' => 'Interview & offer', 'value' => $candidateStats['interview_offer'], 'href' => route('hiring.index', array_filter(['tab' => $tab !== 'all' ? $tab : null, 'status' => 'interview']))],
            ['label' => 'Hired', 'value' => $candidateStats['hired'], 'href' => route('hiring.index', array_filter(['tab' => $tab !== 'all' ? $tab : null, 'status' => 'hired']))],
        ] as $stat)
            <div class="relative rounded-xl border border-rule bg-white px-4 py-3 hover:border-slate-300">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">
                    <a href="{{ $stat['href'] }}" class="after:absolute after:inset-0 focus-visible:outline-none">{{ $stat['label'] }}</a>
                </dt>
                <dd class="mt-1 text-2xl font-bold tabular text-ink">{{ number_format($stat['value']) }}</dd>
            </div>
        @endforeach
    </dl>

    <form method="GET" action="{{ route('hiring.index') }}" data-auto-submit class="flex flex-wrap items-end gap-3 rounded-xl border border-rule bg-white p-3">
        @if ($tab !== 'all')
            <input type="hidden" name="tab" value="{{ $tab }}">
        @endif
        <div class="min-w-56 flex-1">
            <label for="filter-search" class="sr-only">Search candidates</label>
            <input id="filter-search" type="search" name="search" value="{{ $filters['search'] }}"
                placeholder="Search name, email, position or code" maxlength="100"
                class="w-full rounded-lg border-slate-300 text-sm">
        </div>
        <div>
            <label for="filter-status" class="sr-only">Pipeline stage</label>
            <select id="filter-status" name="status" class="rounded-lg border-slate-300 text-sm">
                <option value="">All stages</option>
                <option value="active" @selected($filters['status'] === 'active')>Active pipeline</option>
                @foreach ($stages as $value => $label)
                    <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="filter-branch" class="sr-only">Branch</label>
            <select id="filter-branch" name="branch_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All branches</option>
                @foreach ($branches as $branch)
                    <option value="{{ $branch->id }}" @selected($filters['branch_id'] === $branch->id)>{{ $branch->name }}</option>
                @endforeach
            </select>
        </div>
        @if ($departments->isNotEmpty())
            <div>
                <label for="filter-department" class="sr-only">Department</label>
                <select id="filter-department" name="department_id" class="max-w-48 rounded-lg border-slate-300 text-sm">
                    <option value="">All departments</option>
                    @foreach ($departments as $department)
                        <option value="{{ $department->id }}" @selected($filters['department_id'] === $department->id)>{{ $department->branch->name }} · {{ $department->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        @if ($designations->isNotEmpty())
            <div>
                <label for="filter-designation" class="sr-only">Position</label>
                <select id="filter-designation" name="designation_id" class="max-w-48 rounded-lg border-slate-300 text-sm">
                    <option value="">All positions</option>
                    @foreach ($designations as $designation)
                        <option value="{{ $designation->id }}" @selected($filters['designation_id'] === $designation->id)>{{ $designation->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <div>
            <label for="filter-sort" class="sr-only">Sort</label>
            <select id="filter-sort" name="sort" class="rounded-lg border-slate-300 text-sm">
                <option value="newest" @selected($filters['sort'] === 'newest')>Newest first</option>
                <option value="oldest" @selected($filters['sort'] === 'oldest')>Oldest first</option>
                <option value="name" @selected($filters['sort'] === 'name')>Name A–Z</option>
                <option value="stage" @selected($filters['sort'] === 'stage')>Pipeline stage</option>
            </select>
        </div>
        <noscript><button class="btn btn-quiet">Apply</button></noscript>
    </form>

    @if ($activeFilters->isNotEmpty())
        <div class="flex flex-wrap items-center gap-2 text-sm" aria-label="Active filters">
            <span class="text-ink-soft">{{ $candidates->total() }} {{ $candidates->total() === 1 ? 'candidate' : 'candidates' }} match</span>
            @foreach ($activeFilters as $key => $value)
                @php
                    $chip = match ($key) {
                        'status' => $value === 'active' ? 'Active pipeline' : ($stages[$value] ?? ucfirst((string) $value)),
                        'branch_id' => $branchNames[(int) $value] ?? 'Branch',
                        'department_id' => $departmentNames[(int) $value] ?? 'Department',
                        'designation_id' => $designationNames[(int) $value] ?? 'Position',
                        'search' => '“'.$value.'”',
                        default => (string) $value,
                    };
                @endphp
                <a href="{{ route('hiring.index', array_filter([...request()->except('page'), $key => null])) }}"
                    class="inline-flex items-center gap-1 rounded-full border border-rule bg-white px-2.5 py-0.5 text-ink hover:border-slate-300"
                    aria-label="Remove filter {{ $chip }}">{{ $chip }} <span aria-hidden="true" class="text-ink-soft">×</span></a>
            @endforeach
            <a href="{{ route('hiring.index', array_filter(['tab' => $tab !== 'all' ? $tab : null])) }}" class="font-medium text-hazri-800 underline underline-offset-2">Clear all</a>
        </div>
    @endif

    @if ($candidates->isEmpty())
        <div class="rounded-xl border border-rule bg-white px-6 py-12 text-center">
            @if ($activeFilters->isNotEmpty())
                <p class="font-semibold text-ink">No candidates match these filters.</p>
                <a href="{{ route('hiring.index', array_filter(['tab' => $tab !== 'all' ? $tab : null])) }}"
                    class="mt-3 inline-block text-sm font-semibold text-hazri-800 underline underline-offset-2">Clear filters</a>
            @else
                <svg aria-hidden="true" class="mx-auto size-10 text-slate-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4"><circle cx="9" cy="8" r="3.5"/><path d="M3 19.5c0-3 2.7-5 6-5s6 2 6 5"/><path d="M17 8v6M14 11h6"/></svg>
                <p class="mt-3 font-semibold text-ink">No candidates in the pipeline yet.</p>
                <p class="mx-auto mt-1 max-w-md text-sm text-ink-soft">Add an applicant to track interviews, private documents, and convert offers directly into employee records.</p>
                @if ($canManage)
                    <button type="button" data-dialog-open="new-candidate-drawer" class="btn btn-primary mt-4">Add the first candidate</button>
                @endif
            @endif
        </div>
    @else
        <div class="overflow-hidden rounded-xl border border-rule bg-white" data-hiring-bulk-scope>
            <table class="w-full text-sm">
                <thead class="border-b border-rule bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-ink-soft max-md:hidden">
                    <tr>
                        <th scope="col" class="w-10 px-4 py-2.5">
                            <input type="checkbox" data-bulk-all aria-label="Select all candidates on this page"
                                class="rounded border-slate-300 text-hazri-700 focus:ring-hazri-700">
                        </th>
                        <th scope="col" class="px-4 py-2.5">Candidate</th>
                        <th scope="col" class="px-4 py-2.5">Position & branch</th>
                        <th scope="col" class="px-4 py-2.5">Applied</th>
                        <th scope="col" class="px-4 py-2.5">Activity</th>
                        <th scope="col" class="px-4 py-2.5">Stage</th>
                        <th scope="col" class="px-4 py-2.5 text-right"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-rule">
                    @foreach ($candidates as $candidate)
                        @php
                            $code = 'CAND-'.str_pad((string) $candidate->id, 4, '0', STR_PAD_LEFT);
                            $showUrl = route('hiring.candidates.show', $candidate);
                        @endphp
                        <tr class="group hover:bg-hazri-50/50 max-md:grid max-md:grid-cols-[auto_1fr_auto] max-md:gap-x-3 max-md:gap-y-1 max-md:px-4 max-md:py-3">
                            <td class="px-4 py-3 align-middle max-md:p-0">
                                <input type="checkbox" value="{{ $candidate->id }}" data-bulk-item
                                    data-convertible="{{ $candidate->converted_employee_id ? '0' : '1' }}"
                                    aria-label="Select {{ $candidate->full_name }}"
                                    class="rounded border-slate-300 text-hazri-700 focus:ring-hazri-700">
                            </td>
                            <td class="px-4 py-3 max-md:p-0">
                                <button type="button" data-candidate-open="{{ $showUrl }}"
                                    class="text-left font-semibold text-ink hover:text-hazri-800 hover:underline focus-visible:outline-none">
                                    {{ $candidate->full_name }}
                                </button>
                                <div class="mt-0.5 flex flex-wrap items-center gap-x-2 text-xs text-ink-soft">
                                    <span class="font-mono">{{ $code }}</span>
                                    @if ($canViewSensitive && $candidate->email)
                                        <span>· {{ $candidate->email }}</span>
                                    @endif
                                    @if ($canViewSensitive && $candidate->phone)
                                        <span>· {{ $candidate->phone }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-3 max-md:col-start-2 max-md:row-start-2 max-md:p-0">
                                <div class="font-medium text-ink">{{ $candidate->designation->name }}</div>
                                <div class="text-xs text-ink-soft">{{ $candidate->branch->name }}{{ $candidate->department ? ' · '.$candidate->department->name : '' }}</div>
                            </td>
                            <td class="px-4 py-3 text-ink-soft max-md:hidden">
                                <div>{{ $candidate->applied_on->format('M j, Y') }}</div>
                                <div class="text-xs">{{ $candidate->source ?: 'Direct' }}</div>
                            </td>
                            <td class="px-4 py-3 text-xs text-ink-soft max-md:hidden">
                                <div>{{ $candidate->interviews->count() }} {{ \Illuminate\Support\Str::plural('interview', $candidate->interviews->count()) }}</div>
                                @if ($canViewDocuments)
                                    <div>{{ $candidate->documents->count() }} {{ \Illuminate\Support\Str::plural('document', $candidate->documents->count()) }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 max-md:col-start-3 max-md:row-start-1 max-md:p-0 max-md:text-right">
                                <x-stamp :status="$candidate->status" />
                                @if ($candidate->convertedEmployee)
                                    <div class="mt-1">
                                        <a href="{{ route('employees.show', $candidate->convertedEmployee) }}" class="text-xs font-medium text-hazri-800 underline">{{ $candidate->convertedEmployee->employee_code }}</a>
                                    </div>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right max-md:col-span-3 max-md:p-0 max-md:pt-2">
                                <div class="inline-flex items-center justify-end gap-2">
                                    <button type="button" data-candidate-open="{{ $showUrl }}" class="btn btn-quiet px-2.5 py-1 text-xs">View</button>
                                    @if ($canManage && ! $candidate->converted_employee_id)
                                        <details class="relative inline-block text-left" data-menu>
                                            <summary class="btn btn-quiet list-none px-2 py-1 text-xs cursor-pointer" aria-label="Stage actions for {{ $candidate->full_name }}">···</summary>
                                            <div class="absolute right-0 z-20 mt-1 w-44 rounded-xl border border-rule bg-white py-1 shadow-lg">
                                                @foreach (\App\Models\Candidate::MANUAL_STAGES as $stageKey)
                                                    @if ($stageKey !== $candidate->status)
                                                        <form method="POST" action="{{ route('hiring.candidates.status', $candidate) }}">
                                                            @csrf
                                                            @method('PATCH')
                                                            <input type="hidden" name="status" value="{{ $stageKey }}">
                                                            <button class="block w-full px-3 py-1.5 text-left text-xs text-ink hover:bg-hazri-50">
                                                                Move to {{ \App\Models\Candidate::STAGES[$stageKey] }}
                                                            </button>
                                                        </form>
                                                    @endif
                                                @endforeach
                                            </div>
                                        </details>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $candidates->links() }}
    @endif
</section>

<div data-bulk-bar hidden class="sticky bottom-4 z-30 mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-hazri-700/20 bg-white px-4 py-3 shadow-lg">
    <div class="flex items-center gap-3 text-sm">
        <span class="font-semibold text-ink"><span data-bulk-count>0</span> selected</span>
        <button type="button" data-bulk-clear class="text-xs font-medium text-ink-soft underline hover:text-ink">Clear</button>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('hiring.candidates.export', request()->except('page')) }}"
            data-bulk-export="{{ route('hiring.candidates.export', request()->except('page')) }}"
            class="btn btn-quiet text-xs">
            Export selected CSV
        </a>
        @if ($canManage)
            <form method="POST" action="{{ route('hiring.candidates.bulk') }}" data-bulk-form class="flex flex-wrap items-center gap-2">
                @csrf
                <div data-bulk-inputs></div>
                <label for="bulk-status" class="sr-only">Target pipeline stage</label>
                <select id="bulk-status" name="status" class="rounded-lg border-slate-300 text-xs">
                    @foreach (\App\Models\Candidate::MANUAL_STAGES as $stageKey)
                        <option value="{{ $stageKey }}">{{ \App\Models\Candidate::STAGES[$stageKey] }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-primary text-xs">Move stage</button>
            </form>
            <form method="POST" action="{{ route('hiring.candidates.bulk') }}" data-bulk-form
                data-confirm="Reject the selected unconverted candidates?"
                data-confirm-title="Reject selected candidates"
                data-confirm-button="Reject"
                data-confirm-tone="danger">
                @csrf
                <div data-bulk-inputs></div>
                <input type="hidden" name="status" value="rejected">
                <button type="submit" class="btn btn-danger text-xs">Reject</button>
            </form>
        @endif
    </div>
</div>
