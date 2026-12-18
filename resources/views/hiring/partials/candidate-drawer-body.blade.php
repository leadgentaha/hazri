@php
    $me = auth()->user();
    $canManage = $me->can('hiring.manage');
    $canManageDocs = $me->can('hiring.documents.manage');
    $canConvert = $canManage && $me->can('employees.create') && $canViewSensitive;
    $code = 'CAND-'.str_pad((string) $candidate->id, 4, '0', STR_PAD_LEFT);

    $editField = fn (string $name) => \App\Support\FieldState::attributes($errors, $name, 'candidateEdit');
    $editOld = fn (string $name, $default = '') => \App\Support\FieldState::old($errors, $name, 'candidateEdit', $default);
    $editFailed = $errors->getBag('candidateEdit')->any();

    $interviewField = fn (string $name) => \App\Support\FieldState::attributes($errors, $name, 'interview');
    $interviewOld = fn (string $name, $default = '') => \App\Support\FieldState::old($errors, $name, 'interview', $default);

    $docField = fn (string $name) => \App\Support\FieldState::attributes($errors, $name, 'document');
    $convertField = fn (string $name) => \App\Support\FieldState::attributes($errors, $name, 'convert');
    $convertOld = fn (string $name, $default = '') => \App\Support\FieldState::old($errors, $name, 'convert', $default);
@endphp

<div class="flex h-full flex-col">
    <header class="flex items-start justify-between gap-3 border-b border-rule px-5 py-4">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <h2 id="candidate-detail-title" class="text-base font-bold text-ink">{{ $candidate->full_name }}</h2>
                <x-stamp :status="$candidate->status" />
            </div>
            <p class="mt-0.5 text-xs text-ink-soft">
                <span class="font-mono">{{ $code }}</span> · {{ $candidate->designation->name }} · {{ $candidate->branch->name }}{{ $candidate->department ? ' · '.$candidate->department->name : '' }}
            </p>
        </div>
        <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">
            <svg aria-hidden="true" class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg>
        </button>
    </header>

    <div class="flex-1 space-y-5 overflow-y-auto px-5 py-4 text-sm">
        @if ($candidate->convertedEmployee)
            <div class="rounded-xl border border-rule bg-slate-50 p-3.5">
                <p class="font-semibold text-ink">Converted to employee</p>
                <p class="mt-0.5 text-xs text-ink-soft">Recruitment history is retained on this record.</p>
                <a href="{{ route('employees.show', $candidate->convertedEmployee) }}" class="mt-2 inline-block text-xs font-semibold text-hazri-800 underline">
                    View {{ $candidate->convertedEmployee->full_name }} ({{ $candidate->convertedEmployee->employee_code }}) →
                </a>
            </div>
        @endif

        <section class="rounded-xl border border-rule p-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Profile</h3>
                @if ($canManage && ! $candidate->converted_employee_id)
                    <button type="button" data-toggle-edit class="text-xs font-semibold text-hazri-800 underline">
                        {{ $editFailed ? 'Hide edit' : 'Edit details' }}
                    </button>
                @endif
            </div>
            <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-2.5 text-sm">
                <div>
                    <dt class="text-xs text-ink-soft">Applied on</dt>
                    <dd class="font-medium text-ink">{{ $candidate->applied_on->format('M j, Y') }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-ink-soft">Source</dt>
                    <dd class="font-medium text-ink">{{ $candidate->source ?: '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-ink-soft">Experience</dt>
                    <dd class="font-medium text-ink">{{ $candidate->experience_years !== null ? $candidate->experience_years.' yrs' : '—' }}</dd>
                </div>
                @if ($canViewSensitive)
                    <div>
                        <dt class="text-xs text-ink-soft">Expected salary</dt>
                        <dd class="font-medium text-ink">
                            {{ $candidate->expected_salary ? ($candidate->currency_code.' '.number_format((float) $candidate->expected_salary, 2)) : '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-ink-soft">Email</dt>
                        <dd class="font-medium text-ink break-all">{{ $candidate->email ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-ink-soft">Phone</dt>
                        <dd class="font-medium text-ink">{{ $candidate->phone ?: '—' }}</dd>
                    </div>
                    @if ($candidate->notes)
                        <div class="col-span-2">
                            <dt class="text-xs text-ink-soft">Private notes</dt>
                            <dd class="mt-0.5 whitespace-pre-line text-ink">{{ $candidate->notes }}</dd>
                        </div>
                    @endif
                @endif
            </dl>

            @if ($canManage && ! $candidate->converted_employee_id)
                <form method="POST" action="{{ route('hiring.candidates.update', $candidate) }}" data-candidate-edit-panel @if (! $editFailed) hidden @endif
                    class="mt-4 grid gap-3 border-t border-rule pt-4 sm:grid-cols-2" data-branch-dept-scope>
                    @csrf
                    @method('PATCH')
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-semibold text-ink">Full name</label>
                        <input name="full_name" maxlength="255" required value="{{ $editOld('full_name', $candidate->full_name) }}" {!! $editField('full_name') !!}
                            class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                        <x-field-error name="full_name" bag="candidateEdit" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-ink">Branch</label>
                        <select name="branch_id" required data-branch-select {!! $editField('branch_id') !!} class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}" @selected((int) $editOld('branch_id', $candidate->branch_id) === $branch->id)>{{ $branch->name }}</option>
                            @endforeach
                        </select>
                        <x-field-error name="branch_id" bag="candidateEdit" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-ink">Department</label>
                        <select name="department_id" data-department-select {!! $editField('department_id') !!} class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                            <option value="">Not assigned</option>
                            @foreach ($departments as $department)
                                <option value="{{ $department->id }}" data-branch="{{ $department->branch_id }}" @selected((int) $editOld('department_id', $candidate->department_id) === $department->id)>{{ $department->branch->name }} · {{ $department->name }}</option>
                            @endforeach
                        </select>
                        <x-field-error name="department_id" bag="candidateEdit" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-ink">Position</label>
                        <select name="designation_id" required {!! $editField('designation_id') !!} class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                            @foreach ($designations as $designation)
                                <option value="{{ $designation->id }}" @selected((int) $editOld('designation_id', $candidate->designation_id) === $designation->id)>{{ $designation->name }}</option>
                            @endforeach
                        </select>
                        <x-field-error name="designation_id" bag="candidateEdit" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-ink">Applied on</label>
                        <input type="date" name="applied_on" required value="{{ $editOld('applied_on', $candidate->applied_on->format('Y-m-d')) }}" {!! $editField('applied_on') !!}
                            class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                        <x-field-error name="applied_on" bag="candidateEdit" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-ink">Source</label>
                        <input name="source" maxlength="100" value="{{ $editOld('source', $candidate->source) }}" {!! $editField('source') !!}
                            class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                        <x-field-error name="source" bag="candidateEdit" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-ink">Experience (years)</label>
                        <input type="number" name="experience_years" min="0" max="99.99" step="0.01" value="{{ $editOld('experience_years', $candidate->experience_years) }}" {!! $editField('experience_years') !!}
                            class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                        <x-field-error name="experience_years" bag="candidateEdit" />
                    </div>
                    @if ($canViewSensitive)
                        <div>
                            <label class="block text-xs font-semibold text-ink">Email</label>
                            <input type="email" name="email" maxlength="255" value="{{ $editOld('email', $candidate->email) }}" {!! $editField('email') !!}
                                class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                            <x-field-error name="email" bag="candidateEdit" />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-ink">Phone</label>
                            <input name="phone" maxlength="32" value="{{ $editOld('phone', $candidate->phone) }}" {!! $editField('phone') !!}
                                class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                            <x-field-error name="phone" bag="candidateEdit" />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-ink">Expected salary</label>
                            <input type="number" name="expected_salary" min="0.01" max="999999999999.99" step="0.01" value="{{ $editOld('expected_salary', $candidate->expected_salary) }}" {!! $editField('expected_salary') !!}
                                class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                            <x-field-error name="expected_salary" bag="candidateEdit" />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-ink">Currency</label>
                            <input name="currency_code" minlength="3" maxlength="3" pattern="[A-Za-z]{3}" value="{{ $editOld('currency_code', $candidate->currency_code) }}" {!! $editField('currency_code') !!}
                                class="mt-1 block w-full rounded-lg border-slate-300 text-sm uppercase">
                            <x-field-error name="currency_code" bag="candidateEdit" />
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-ink">Private notes</label>
                            <textarea name="notes" maxlength="5000" rows="2" {!! $editField('notes') !!} class="mt-1 block w-full rounded-lg border-slate-300 text-sm">{{ $editOld('notes', $candidate->notes) }}</textarea>
                            <x-field-error name="notes" bag="candidateEdit" />
                        </div>
                    @endif
                    <div class="flex justify-end gap-2 sm:col-span-2">
                        <button type="submit" class="btn btn-primary text-xs">Save changes</button>
                    </div>
                </form>
            @endif
        </section>

        @if ($canManage && ! $candidate->converted_employee_id)
            <section class="rounded-xl border border-rule p-4">
                <h3 class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Pipeline stage</h3>
                <form method="POST" action="{{ route('hiring.candidates.status', $candidate) }}" class="mt-2.5 flex flex-wrap items-center gap-2">
                    @csrf
                    @method('PATCH')
                    <label for="drawer-status-{{ $candidate->id }}" class="sr-only">Pipeline stage</label>
                    <select id="drawer-status-{{ $candidate->id }}" name="status" class="flex-1 rounded-lg border-slate-300 text-sm">
                        @foreach (\App\Models\Candidate::MANUAL_STAGES as $stageKey)
                            <option value="{{ $stageKey }}" @selected($candidate->status === $stageKey)>{{ \App\Models\Candidate::STAGES[$stageKey] }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn btn-quiet">Update stage</button>
                </form>
            </section>
        @endif

        @if ($canConvert && $candidate->status === 'offer' && ! $candidate->converted_employee_id)
            <section class="rounded-xl border border-hazri-700/30 bg-hazri-50/40 p-4">
                <h3 class="text-xs font-semibold uppercase tracking-wide text-hazri-800">Hire & convert to employee</h3>
                <p class="mt-0.5 text-xs text-ink-soft">Creates an active employee record and retains recruitment history.</p>
                <form method="POST" action="{{ route('hiring.candidates.convert', $candidate) }}" class="mt-3 grid gap-2.5 sm:grid-cols-3">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold text-ink">Employee code</label>
                        <input name="employee_code" maxlength="64" pattern="[A-Za-z0-9_-]+" required placeholder="e.g. EMP-101"
                            value="{{ $convertOld('employee_code') }}" {!! $convertField('employee_code') !!}
                            class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                        <x-field-error name="employee_code" bag="convert" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-ink">Joining date</label>
                        <input type="date" name="joining_date" required value="{{ $convertOld('joining_date', today()->format('Y-m-d')) }}" {!! $convertField('joining_date') !!}
                            class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                        <x-field-error name="joining_date" bag="convert" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-ink">Employment type</label>
                        <input name="employment_type" maxlength="64" required placeholder="Full-time"
                            value="{{ $convertOld('employment_type', 'Full-time') }}" {!! $convertField('employment_type') !!}
                            class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                        <x-field-error name="employment_type" bag="convert" />
                    </div>
                    <div class="sm:col-span-3">
                        <button type="submit" class="btn btn-primary w-full justify-center">Hire & create employee</button>
                    </div>
                </form>
            </section>
        @endif

        <section class="rounded-xl border border-rule p-4">
            <h3 class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Interviews ({{ $candidate->interviews->count() }})</h3>
            @if ($candidate->interviews->isNotEmpty())
                <ul class="mt-3 divide-y divide-rule">
                    @foreach ($candidate->interviews as $interview)
                        <li class="py-2.5 first:pt-0 last:pb-0">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="font-semibold text-ink">{{ $interview->stage }}</span>
                                <x-stamp :status="$interview->outcome === 'pass' ? 'approved' : ($interview->outcome === 'fail' ? 'rejected' : 'pending')">
                                    {{ ucfirst($interview->outcome ?? 'pending') }}
                                </x-stamp>
                            </div>
                            <p class="mt-0.5 text-xs text-ink-soft">
                                {{ $interview->scheduled_at?->format('M j, Y H:i') ?? 'Unscheduled' }}
                                {{ $interview->rating ? ' · Rating '.$interview->rating.'/5' : '' }}
                            </p>
                            @if ($canViewSensitive && $interview->notes)
                                <p class="mt-1 whitespace-pre-line text-xs text-ink-soft">{{ $interview->notes }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="mt-2 text-xs text-ink-soft">No interview stages recorded yet.</p>
            @endif

            @if ($canManage && ! $candidate->converted_employee_id)
                <form method="POST" action="{{ route('hiring.candidates.interviews.store', $candidate) }}" class="mt-4 grid gap-2.5 border-t border-rule pt-3 sm:grid-cols-2">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold text-ink">Stage</label>
                        <input name="stage" maxlength="100" required placeholder="e.g. Technical interview"
                            value="{{ $interviewOld('stage') }}" {!! $interviewField('stage') !!}
                            class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                        <x-field-error name="stage" bag="interview" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-ink">Scheduled at</label>
                        <input type="datetime-local" name="scheduled_at" value="{{ $interviewOld('scheduled_at') }}" {!! $interviewField('scheduled_at') !!}
                            class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                        <x-field-error name="scheduled_at" bag="interview" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-ink">Outcome</label>
                        <select name="outcome" {!! $interviewField('outcome') !!} class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                            <option value="pending" @selected($interviewOld('outcome', 'pending') === 'pending')>Pending</option>
                            <option value="pass" @selected($interviewOld('outcome') === 'pass')>Pass</option>
                            <option value="fail" @selected($interviewOld('outcome') === 'fail')>Fail</option>
                        </select>
                        <x-field-error name="outcome" bag="interview" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-ink">Rating</label>
                        <select name="rating" {!! $interviewField('rating') !!} class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                            <option value="">No rating</option>
                            @foreach (range(1, 5) as $rating)
                                <option value="{{ $rating }}" @selected((string) $interviewOld('rating') === (string) $rating)>{{ $rating }}/5</option>
                            @endforeach
                        </select>
                        <x-field-error name="rating" bag="interview" />
                    </div>
                    @if ($canViewSensitive)
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-ink">Private interview notes</label>
                            <textarea name="notes" maxlength="5000" rows="2" {!! $interviewField('notes') !!}
                                class="mt-1 block w-full rounded-lg border-slate-300 text-sm">{{ $interviewOld('notes') }}</textarea>
                            <x-field-error name="notes" bag="interview" />
                        </div>
                    @endif
                    <div class="sm:col-span-2">
                        <button type="submit" class="btn btn-quiet w-full justify-center">Record interview</button>
                    </div>
                </form>
            @endif
        </section>

        @if ($canViewDocuments || ($canManageDocs && ! $candidate->converted_employee_id))
            <section class="rounded-xl border border-rule p-4">
                <h3 class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Private documents</h3>
                @if ($canViewDocuments && $candidate->documents->isNotEmpty())
                    <ul class="mt-2.5 divide-y divide-rule">
                        @foreach ($candidate->documents as $document)
                            <li class="flex items-center justify-between gap-2 py-2 first:pt-0 last:pb-0">
                                <div class="min-w-0">
                                    <a href="{{ route('hiring.candidates.documents.download', [$candidate, $document]) }}"
                                        class="block truncate font-medium text-hazri-800 underline">{{ $document->original_name }}</a>
                                    <span class="text-xs text-ink-soft">{{ $document->category }} · {{ number_format($document->size_bytes / 1024, 1) }} KB</span>
                                </div>
                                <a href="{{ route('hiring.candidates.documents.download', [$candidate, $document]) }}" class="btn btn-quiet px-2.5 py-1 text-xs">Download</a>
                            </li>
                        @endforeach
                    </ul>
                @elseif ($canViewDocuments)
                    <p class="mt-2 text-xs text-ink-soft">No documents uploaded yet.</p>
                @endif

                @if ($canManageDocs && ! $candidate->converted_employee_id)
                    <form method="POST" enctype="multipart/form-data" action="{{ route('hiring.candidates.documents.store', $candidate) }}"
                        class="mt-3 grid gap-2.5 border-t border-rule pt-3 sm:grid-cols-2">
                        @csrf
                        <div>
                            <label class="block text-xs font-semibold text-ink">Category</label>
                            <input name="category" maxlength="64" required placeholder="CV / Certificate" {!! $docField('category') !!}
                                class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                            <x-field-error name="category" bag="document" />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-ink">File (PDF, DOC, JPG, PNG)</label>
                            <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" required {!! $docField('file') !!}
                                class="mt-1 block w-full text-xs">
                            <x-field-error name="file" bag="document" />
                        </div>
                        <div class="sm:col-span-2">
                            <button type="submit" class="btn btn-quiet w-full justify-center">Upload private document</button>
                        </div>
                    </form>
                @endif
            </section>
        @endif
    </div>
</div>
