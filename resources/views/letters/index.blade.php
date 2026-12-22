@extends('layouts.app')

@section('title', 'HR letters')
@section('heading', 'HR letters')

@section('content')
    @php
        $me = auth()->user();
        $types = \App\Models\HrLetterTemplate::TYPES;
        $issueField = fn (string $name) => \App\Support\FieldState::attributes($errors, $name, 'issue');
        $issueOld = fn (string $name, $default = '') => \App\Support\FieldState::old($errors, $name, 'issue', $default);
        $issueFailed = $errors->getBag('issue')->any();
        $openIssue = $canIssue && ($issueFailed || request()->boolean('issue'));
        $selectedEmployee = (int) $issueOld('employee_id', request()->integer('employee') ?: 0);
        $selectedTemplate = (int) $issueOld('template_id', request()->integer('template') ?: 0);
        $revokeFailed = $errors->getBag('revoke')->any();
        $activeFilters = collect($filters)->except('sort')->filter(fn ($value) => $value !== null && $value !== '');
        $filterParam = ['template' => 'template_name'];
        $canDownload = $me->can('letters.download');
        $canRevoke = $me->can('letters.revoke');
    @endphp

    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            @include('letters.partials.tabs', ['current' => 'index'])
            <div class="flex flex-wrap gap-2">
                @if ($counts['total'] > 0)
                    <a href="{{ route('letters.export', request()->except('page')) }}" class="btn btn-quiet">
                        <svg aria-hidden="true" class="size-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M8 2.5v8M4.5 7 8 10.5 11.5 7M3 13.5h10"/></svg>
                        Export CSV
                    </a>
                    @if ($canDownload)
                        <a href="{{ route('letters.register.print', request()->except('page')) }}" target="_blank" rel="noopener" class="btn btn-quiet">Print A4</a>
                    @endif
                @endif
                @if ($canIssue)
                    <button type="button" data-dialog-open="issue-letter" class="btn btn-primary">
                        <svg aria-hidden="true" class="size-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2"><path d="M8 3v10M3 8h10"/></svg>
                        Issue letter
                    </button>
                @endif
            </div>
        </div>

        {{-- At-a-glance counts; each one is also a shortcut to the matching filter. --}}
        <dl class="grid grid-cols-2 gap-3 md:grid-cols-4">
            @foreach ([
                ['label' => 'Active letters', 'value' => $counts['active'], 'href' => route('letters.index', ['status' => 'issued'])],
                ['label' => 'Issued this month', 'value' => $counts['this_month'], 'href' => null],
                ['label' => 'Revoked', 'value' => $counts['revoked'], 'href' => route('letters.index', ['status' => 'revoked'])],
                ['label' => 'All letters', 'value' => $counts['total'], 'href' => route('letters.index')],
            ] as $stat)
                <div class="relative rounded-xl border border-rule bg-white px-4 py-3 {{ $stat['href'] ? 'hover:border-slate-300' : '' }}">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">
                        @if ($stat['href'])
                            <a href="{{ $stat['href'] }}" class="after:absolute after:inset-0 focus-visible:outline-none">{{ $stat['label'] }}</a>
                        @else
                            {{ $stat['label'] }}
                        @endif
                    </dt>
                    <dd class="mt-1 text-2xl font-bold tabular">{{ number_format($stat['value']) }}</dd>
                </div>
            @endforeach
        </dl>

        <form method="GET" action="{{ route('letters.index') }}" data-auto-submit class="flex flex-wrap items-end gap-3 rounded-xl border border-rule bg-white p-3">
            <div class="min-w-56 flex-1">
                <label for="filter-search" class="sr-only">Search letters</label>
                <input id="filter-search" type="search" name="search" value="{{ $filters['search'] }}" placeholder="Search employee, code or document number" maxlength="100" class="w-full rounded-lg border-slate-300 text-sm">
            </div>
            <div>
                <label for="filter-type" class="sr-only">Letter type</label>
                <select id="filter-type" name="type" class="rounded-lg border-slate-300 text-sm">
                    <option value="">All types</option>
                    @foreach ($types as $value => $type)<option value="{{ $value }}" @selected($filters['type'] === $value)>{{ $type['label'] }}</option>@endforeach
                </select>
            </div>
            @if ($templateNames->isNotEmpty())
                <div>
                    <label for="filter-template" class="sr-only">Template</label>
                    <select id="filter-template" name="template_name" class="max-w-56 rounded-lg border-slate-300 text-sm">
                        <option value="">All templates</option>
                        @foreach ($templateNames as $name)<option value="{{ $name }}" @selected($filters['template'] === $name)>{{ $name }}</option>@endforeach
                    </select>
                </div>
            @endif
            <div>
                <label for="filter-status" class="sr-only">Status</label>
                <select id="filter-status" name="status" class="rounded-lg border-slate-300 text-sm">
                    <option value="">Any status</option>
                    <option value="issued" @selected($filters['status'] === 'issued')>Active</option>
                    <option value="revoked" @selected($filters['status'] === 'revoked')>Revoked</option>
                </select>
            </div>
            <div>
                <label for="filter-sort" class="sr-only">Sort</label>
                <select id="filter-sort" name="sort" class="rounded-lg border-slate-300 text-sm">
                    <option value="newest" @selected($filters['sort'] === 'newest')>Newest first</option>
                    <option value="oldest" @selected($filters['sort'] === 'oldest')>Oldest first</option>
                    <option value="employee" @selected($filters['sort'] === 'employee')>Employee A–Z</option>
                    <option value="number" @selected($filters['sort'] === 'number')>Document number</option>
                </select>
            </div>
            <noscript><button class="btn btn-quiet">Apply</button></noscript>
        </form>

        @if ($activeFilters->isNotEmpty())
            <div class="flex flex-wrap items-center gap-2 text-sm" aria-label="Active filters">
                <span class="text-ink-soft">{{ $letters->total() }} {{ $letters->total() === 1 ? 'letter' : 'letters' }} match</span>
                @foreach ($activeFilters as $key => $value)
                    @php
                        $chip = match ($key) {
                            'status' => $value === 'issued' ? 'Active' : 'Revoked',
                            'type' => $types[$value]['label'] ?? $value,
                            'search' => '“'.$value.'”',
                            default => $value,
                        };
                        $param = $filterParam[$key] ?? $key;
                    @endphp
                    <a href="{{ route('letters.index', array_filter([...request()->except('page'), $param => null])) }}"
                        class="inline-flex items-center gap-1 rounded-full border border-rule bg-white px-2.5 py-0.5 text-ink hover:border-slate-300"
                        aria-label="Remove filter {{ $chip }}">{{ $chip }} <span aria-hidden="true" class="text-ink-soft">×</span></a>
                @endforeach
                <a href="{{ route('letters.index') }}" class="font-medium text-hazri-800 underline underline-offset-2">Clear all</a>
            </div>
        @endif

        @if ($letters->isEmpty())
            <div class="rounded-xl border border-rule bg-white px-6 py-12 text-center">
                @if ($activeFilters->isNotEmpty())
                    <p class="font-semibold">No letters match these filters.</p>
                    <a href="{{ route('letters.index') }}" class="mt-3 inline-block text-sm font-semibold text-hazri-800 underline underline-offset-2">Clear filters</a>
                @else
                    <svg aria-hidden="true" class="mx-auto size-10 text-slate-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4"><path d="M6 3.5h7l4 4V20a.5.5 0 0 1-.5.5h-10A.5.5 0 0 1 6 20z"/><path d="M13 3.5V8h4M9 12h5M9 15.5h5"/></svg>
                    <p class="mt-3 font-semibold">No letters issued yet.</p>
                    <p class="mx-auto mt-1 max-w-md text-sm text-ink-soft">
                        @if ($issueTemplates->isEmpty())
                            Start by creating a template, such as an experience letter or a salary certificate. Then issue it to any employee in a few clicks.
                        @else
                            Pick an employee and a template, check the preview, and the letter is ready to print or download.
                        @endif
                    </p>
                    <div class="mt-4 flex flex-wrap justify-center gap-2">
                        @if ($issueTemplates->isEmpty())
                            @can('letters.create')
                                <a href="{{ route('letters.templates', ['new' => 1]) }}" class="btn btn-primary">Create a template</a>
                            @endcan
                        @elseif ($canIssue)
                            <button type="button" data-dialog-open="issue-letter" class="btn btn-primary">Issue the first letter</button>
                        @endif
                    </div>
                @endif
            </div>
        @else
            <div class="overflow-hidden rounded-xl border border-rule bg-white">
                <table class="w-full text-sm">
                    <thead class="border-b border-rule bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-ink-soft max-md:hidden">
                        <tr>
                            <th scope="col" class="px-4 py-2.5">Letter</th>
                            <th scope="col" class="px-4 py-2.5">Employee</th>
                            <th scope="col" class="px-4 py-2.5">Issued</th>
                            <th scope="col" class="px-4 py-2.5">Status</th>
                            <th scope="col" class="px-4 py-2.5 text-right"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-rule">
                        @foreach ($letters as $letter)
                            @php
                                $restricted = $letter->contains_salary && ! $canSeeSalary;
                                $active = $letter->status === 'issued';
                            @endphp
                            <tr class="align-top hover:bg-hazri-50/40 max-md:grid max-md:grid-cols-[1fr_auto] max-md:gap-x-3 max-md:gap-y-1.5 max-md:px-4 max-md:py-3">
                                <td class="px-4 py-3 max-md:p-0">
                                    <span class="font-semibold text-ink">{{ $letter->title }}</span>
                                    <span class="mt-0.5 block text-xs text-ink-soft">
                                        <span class="font-mono text-[0.75rem] text-ink">{{ $letter->document_number }}</span>
                                        · {{ \App\Models\HrLetterTemplate::typeLabel($letter->template?->letter_type) }}{{ $letter->template_version ? ' · v'.$letter->template_version : '' }}
                                        @if ($letter->contains_salary && $letter->template?->letter_type !== 'salary') · <span title="Shows salary; needs salary permissions to open">Salary</span>@endif
                                    </span>
                                </td>
                                <td class="px-4 py-3 max-md:col-span-2 max-md:row-start-2 max-md:p-0">
                                    @if ($me->can('employees.view'))
                                        <a href="{{ route('employees.show', $letter->employee_id) }}" class="font-medium text-ink hover:text-hazri-800 hover:underline">{{ $letter->employee->full_name }}</a>
                                    @else
                                        <span class="font-medium">{{ $letter->employee->full_name }}</span>
                                    @endif
                                    <span class="block text-xs text-ink-soft">{{ $letter->employee->employee_code }}{{ $letter->employee->branch ? ' · '.$letter->employee->branch->name : '' }}</span>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 max-md:col-span-2 max-md:row-start-3 max-md:p-0 max-md:text-xs max-md:text-ink-soft">
                                    <span class="max-md:hidden">{{ $letter->issued_on->format('j M Y') }}</span>
                                    <span class="md:hidden">Issued {{ $letter->issued_on->format('j M Y') }}</span>
                                    @if ($letter->issuer)<span class="block text-xs text-ink-soft max-md:inline">by {{ $letter->issuer->name }}</span>@endif
                                </td>
                                <td class="px-4 py-3 max-md:col-start-2 max-md:row-start-1 max-md:p-0 max-md:text-right">
                                    <x-stamp :status="$letter->status">{{ $active ? 'Active' : 'Revoked' }}</x-stamp>
                                    @unless ($active)
                                        <span class="mt-1 block text-xs text-ink-soft">
                                            {{ $letter->revoked_at?->format('j M Y') }}{{ $letter->revoker ? ' · '.$letter->revoker->name : '' }}
                                        </span>
                                        @if ($letter->revocation_reason)
                                            <span class="mt-0.5 block max-w-48 truncate text-xs text-ink-soft max-md:ml-auto" title="{{ $letter->revocation_reason }}">“{{ $letter->revocation_reason }}”</span>
                                        @endif
                                    @endunless
                                </td>
                                <td class="px-4 py-3 text-right max-md:col-span-2 max-md:row-start-4 max-md:p-0 max-md:pt-1 max-md:text-left">
                                    @if ($active)
                                        <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                            @if ($canDownload && ! $restricted)
                                                <a href="{{ route('letters.print', $letter) }}" class="btn btn-quiet px-2.5 py-1.5 text-xs" target="_blank" rel="noopener">
                                                    <svg aria-hidden="true" class="size-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M1.5 8S4 3.5 8 3.5 14.5 8 14.5 8 12 12.5 8 12.5 1.5 8 1.5 8z"/><circle cx="8" cy="8" r="2"/></svg>
                                                    View<span class="sr-only"> {{ $letter->document_number }}</span>
                                                </a>
                                                <a href="{{ route('letters.pdf', $letter) }}" class="btn btn-quiet px-2.5 py-1.5 text-xs">
                                                    <svg aria-hidden="true" class="size-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M8 2.5v8M4.5 7 8 10.5 11.5 7M3 13.5h10"/></svg>
                                                    PDF<span class="sr-only"> of {{ $letter->document_number }}</span>
                                                </a>
                                            @elseif ($restricted)
                                                <span class="text-xs text-ink-soft">Salary permissions needed</span>
                                            @endif
                                            @if ($canRevoke)
                                                <button type="button" class="btn btn-quiet px-2.5 py-1.5 text-xs text-red-800 hover:bg-red-50"
                                                    data-revoke="{{ route('letters.revoke', $letter) }}" data-revoke-id="{{ $letter->id }}"
                                                    data-revoke-label="{{ $letter->document_number }} · {{ $letter->title }} for {{ $letter->employee->full_name }}">
                                                    Revoke<span class="sr-only"> {{ $letter->document_number }}</span>
                                                </button>
                                            @endif
                                        </div>
                                    @else
                                        <span class="text-xs text-ink-soft">Kept for the record</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $letters->links() }}
        @endif
    </div>

    {{-- Revoke: one shared dialog; the row's button fills in which letter. --}}
    @if ($canRevoke)
        @php($revokeId = $revokeFailed ? (int) old('revoke_letter') : 0)
        <dialog id="revoke-letter" data-dialog data-revoke-dialog @if ($revokeId) data-open-on-load @endif aria-labelledby="revoke-title"
            class="confirm-dialog m-auto w-[calc(100%-2rem)] max-w-lg rounded-xl border border-rule bg-white p-0 text-ink shadow-xl">
            <form method="POST" action="{{ $revokeId ? route('letters.revoke', $revokeId) : route('letters.index') }}" class="p-5">
                @csrf
                <input type="hidden" name="revoke_letter" value="{{ $revokeId ?: '' }}" data-revoke-id-input>
                <h2 id="revoke-title" class="text-base font-semibold">Revoke this letter?</h2>
                <p class="mt-1 text-sm text-ink-soft" data-revoke-label></p>
                <p class="mt-3 rounded-lg bg-slate-50 px-3 py-2 text-xs leading-5 text-ink-soft">
                    A revoked letter can no longer be printed or downloaded. It stays in the register with its reason, and the action is recorded in the audit log. This cannot be undone.
                </p>
                <label for="revoke-reason" class="mt-4 block text-sm font-medium">Reason</label>
                <textarea id="revoke-reason" name="reason" rows="3" maxlength="2000" required {!! \App\Support\FieldState::attributes($errors, 'reason', 'revoke') !!}
                    class="mt-1 w-full text-sm" placeholder="Why is this letter being withdrawn?">{{ $revokeFailed ? old('reason') : '' }}</textarea>
                <x-field-error name="reason" bag="revoke" />
                <div class="mt-2 flex flex-wrap gap-1.5" aria-label="Common reasons">
                    @foreach (['Issued in error', 'Details were incorrect', 'Replaced by a corrected letter', 'Requested by the employee'] as $reason)
                        <button type="button" data-reason="{{ $reason }}" class="rounded-full border border-rule px-2.5 py-0.5 text-xs text-ink-soft hover:border-slate-300 hover:text-ink">{{ $reason }}</button>
                    @endforeach
                </div>
                <div class="mt-5 flex flex-wrap justify-end gap-2">
                    <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                    <button class="btn btn-danger">Revoke letter</button>
                </div>
            </form>
        </dialog>
    @endif

    {{-- Issue a letter: choose who and which template, check the live preview, issue. --}}
    @if ($canIssue)
        <dialog id="issue-letter" data-dialog @if ($openIssue) data-open-on-load @endif aria-labelledby="issue-title"
            class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-5xl border-l border-rule bg-white p-0 text-ink shadow-2xl">
            <form method="POST" action="{{ route('letters.issue') }}" class="flex h-full flex-col" data-issue-form
                data-preview-url="{{ route('letters.preview') }}" data-next-numbers='@json($nextNumbers)'>
                @csrf
                <header class="flex items-center justify-between border-b border-rule px-5 py-4">
                    <div>
                        <h2 id="issue-title" class="text-base font-semibold">Issue a letter</h2>
                        <p class="text-xs text-ink-soft">The letter is saved as an encrypted snapshot. Later template edits do not change it.</p>
                    </div>
                    <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">
                        <svg aria-hidden="true" class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg>
                    </button>
                </header>

                @if ($issueTemplates->isEmpty())
                    <div class="flex flex-1 flex-col items-center justify-center px-6 text-center">
                        <p class="font-semibold">There are no active templates yet.</p>
                        <p class="mt-1 max-w-sm text-sm text-ink-soft">A template holds the wording of a letter, with fields such as the employee's name filled in automatically.</p>
                        @can('letters.create')
                            <a href="{{ route('letters.templates', ['new' => 1]) }}" class="btn btn-primary mt-4">Create a template</a>
                        @endcan
                    </div>
                @else
                    <div class="grid min-h-0 flex-1 overflow-y-auto md:grid-cols-[minmax(0,24rem)_minmax(0,1fr)] md:overflow-hidden">
                        <div class="space-y-6 border-rule px-5 py-5 md:overflow-y-auto md:border-r">
                            {{-- 1. Employee --}}
                            <fieldset>
                                <legend class="flex w-full items-baseline justify-between text-sm font-semibold">
                                    <span><span class="mr-1.5 inline-flex size-5 items-center justify-center rounded-full bg-hazri-50 text-xs text-hazri-800">1</span>Employee</span>
                                    <span class="text-xs font-normal text-ink-soft" data-emp-count>{{ $employees->count() }} {{ $employees->count() === 1 ? 'person' : 'people' }}</span>
                                </legend>
                                <label for="issue-emp-search" class="sr-only">Search employees</label>
                                <input id="issue-emp-search" type="search" data-emp-search placeholder="Search name, code, designation or branch" autocomplete="off" class="mt-2 w-full text-sm">
                                <div data-emp-list role="radiogroup" aria-label="Employee" {!! $issueField('employee_id') !!}
                                    class="mt-2 max-h-60 divide-y divide-rule overflow-y-auto rounded-lg border border-rule">
                                    @forelse ($employees as $employee)
                                        <label data-emp-row data-search="{{ mb_strtolower($employee->full_name.' '.$employee->employee_code.' '.($employee->branch?->name ?? '').' '.($employee->designation?->name ?? '')) }}"
                                            class="flex cursor-pointer items-center gap-3 px-3 py-2 text-sm hover:bg-slate-50 has-[:checked]:bg-hazri-50">
                                            <input type="radio" name="employee_id" value="{{ $employee->id }}" data-label="{{ $employee->full_name }}" @checked($selectedEmployee === $employee->id) required>
                                            <span class="min-w-0 flex-1">
                                                <span class="block truncate font-medium">{{ $employee->full_name }}</span>
                                                <span class="block truncate text-xs text-ink-soft">{{ $employee->employee_code }}{{ $employee->designation ? ' · '.$employee->designation->name : '' }}{{ $employee->branch ? ' · '.$employee->branch->name : '' }}</span>
                                            </span>
                                        </label>
                                    @empty
                                        <p class="px-3 py-4 text-center text-sm text-ink-soft">No active employees in your branches.</p>
                                    @endforelse
                                    <p data-emp-empty hidden class="px-3 py-4 text-center text-sm text-ink-soft">No one matches that search.</p>
                                </div>
                                <x-field-error name="employee_id" bag="issue" />
                            </fieldset>

                            {{-- 2. Template --}}
                            <fieldset>
                                <legend class="text-sm font-semibold"><span class="mr-1.5 inline-flex size-5 items-center justify-center rounded-full bg-hazri-50 text-xs text-hazri-800">2</span>Template</legend>
                                <div class="mt-2 space-y-1.5">
                                    @foreach ($issueTemplates->sortBy(fn ($t) => array_search($t->letter_type, array_keys($types)).'-'.$t->name) as $template)
                                        @php($salaryTemplate = \App\Support\LetterPlaceholders::needsSalary($template->body))
                                        <label class="flex cursor-pointer items-start gap-3 rounded-lg border border-rule px-3 py-2 text-sm hover:border-slate-300 has-[:checked]:border-hazri-600 has-[:checked]:bg-hazri-50 has-[:disabled]:cursor-not-allowed has-[:disabled]:opacity-60">
                                            <input type="radio" name="template_id" value="{{ $template->id }}" data-type="{{ $template->letter_type }}" data-label="{{ $template->name }}" class="mt-0.5"
                                                @checked($selectedTemplate === $template->id) @disabled($salaryTemplate && ! $canSeeSalary) required {!! $issueField('template_id') !!}>
                                            <span class="min-w-0 flex-1">
                                                <span class="block font-medium">{{ $template->name }}</span>
                                                <span class="block text-xs text-ink-soft">
                                                    {{ \App\Models\HrLetterTemplate::typeLabel($template->letter_type) }} · v{{ $template->version }}
                                                    @if ($salaryTemplate) · {{ $canSeeSalary ? 'Includes salary' : 'Includes salary; you need salary permissions' }}@endif
                                                </span>
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                                <x-field-error name="template_id" bag="issue" />
                                @can('letters.create')
                                    <a href="{{ route('letters.templates') }}" class="mt-2 inline-block text-xs font-medium text-hazri-800 underline underline-offset-2">Manage templates</a>
                                @endcan
                            </fieldset>

                            {{-- 3. Details --}}
                            <fieldset class="space-y-4">
                                <legend class="text-sm font-semibold"><span class="mr-1.5 inline-flex size-5 items-center justify-center rounded-full bg-hazri-50 text-xs text-hazri-800">3</span>Details</legend>
                                <div>
                                    <label for="issue-date" class="text-sm font-medium">Issue date</label>
                                    <input id="issue-date" type="date" name="issued_on" value="{{ $issueOld('issued_on', today()->format('Y-m-d')) }}" required {!! $issueField('issued_on') !!} class="mt-1 w-full text-sm">
                                    <x-field-error name="issued_on" bag="issue" />
                                </div>
                                <div>
                                    <label for="issue-number" class="text-sm font-medium">Document number <span class="font-normal text-ink-soft">(optional)</span></label>
                                    <input id="issue-number" name="document_number" value="{{ $issueOld('document_number') }}" maxlength="100" pattern="[A-Za-z0-9._\-]+" autocomplete="off"
                                        data-number-input placeholder="Numbered automatically" {!! $issueField('document_number') !!} class="mt-1 w-full font-mono text-sm">
                                    <x-field-error name="document_number" bag="issue" />
                                    <p class="mt-1 text-xs text-ink-soft" data-number-hint>Leave blank to use the next number in sequence.</p>
                                </div>
                            </fieldset>
                        </div>

                        {{-- Live preview --}}
                        <section class="flex min-h-0 flex-col bg-paper max-md:border-t max-md:border-rule" aria-labelledby="issue-preview-title">
                            <div class="flex items-center justify-between px-5 pb-2 pt-4">
                                <h3 id="issue-preview-title" class="text-sm font-semibold">Preview</h3>
                                <span class="text-xs text-ink-soft" data-preview-status aria-live="polite"></span>
                            </div>
                            <div class="min-h-0 flex-1 px-5 pb-5 md:overflow-y-auto">
                                <div data-preview-warnings class="mb-3 space-y-2" hidden></div>
                                <article data-preview class="mx-auto min-h-[28rem] max-w-[42rem] rounded-sm border border-rule bg-white px-6 py-8 text-[0.875rem] leading-6 text-ink sm:px-12">
                                    <div data-preview-empty class="flex min-h-[24rem] flex-col items-center justify-center text-center text-sm text-ink-soft">
                                        <svg aria-hidden="true" class="size-10 text-slate-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4"><path d="M6 3.5h7l4 4V20a.5.5 0 0 1-.5.5h-10A.5.5 0 0 1 6 20z"/><path d="M13 3.5V8h4M9 12h5M9 15.5h5"/></svg>
                                        <p class="mt-3" data-preview-message>Choose an employee and a template<br>to see the finished letter here.</p>
                                    </div>
                                    <div data-preview-content hidden>
                                        <div class="flex items-start justify-between gap-4 border-b border-rule pb-3">
                                            <p class="text-base font-bold">{{ config('app.name') }}</p>
                                            <p class="text-right text-xs text-ink-soft"><span class="block font-mono" data-pv="document_number"></span><span data-pv="issued_on"></span></p>
                                        </div>
                                        <h4 class="mt-5 text-center text-sm font-bold uppercase tracking-wide" data-pv="title"></h4>
                                        <div class="mt-4 whitespace-pre-wrap break-words" data-pv="body"></div>
                                        <div class="mt-10">
                                            <div class="w-48 border-t border-ink-soft pt-1 text-xs text-ink-soft">Authorized signature</div>
                                            <p class="mt-1 text-sm font-semibold" data-pv="signatory_name"></p>
                                            <p class="text-xs text-ink-soft" data-pv="signatory_title"></p>
                                        </div>
                                    </div>
                                </article>
                            </div>
                        </section>
                    </div>
                @endif

                <footer class="flex flex-wrap items-center justify-end gap-2 border-t border-rule px-5 py-4">
                    <p class="mr-auto text-xs text-ink-soft max-sm:w-full" data-issue-summary></p>
                    <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                    @if ($issueTemplates->isNotEmpty())
                        <button class="btn btn-primary" data-issue-submit>Issue and open letter</button>
                    @endif
                </footer>
            </form>
        </dialog>
    @endif
@endsection
