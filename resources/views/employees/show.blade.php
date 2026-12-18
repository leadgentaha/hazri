@extends('layouts.app')

@section('title', $employee->full_name)
@section('heading', 'Employee profile')

@section('content')
    @if (session('status'))
        <div role="status" class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
    @endif

    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('employees.index') }}" class="text-sm font-medium text-hazri-800 hover:text-ink">← Back to directory</a>
        <div class="flex flex-wrap gap-2">
            @if (! $employee->archived_at)
                @can('employees.update')
                    <a href="{{ route('employees.edit', $employee) }}" class="btn btn-quiet">Edit record</a>
                @endcan
                @can('employees.archive')
                    <form method="POST" action="{{ route('employees.archive', $employee) }}"
                        data-confirm="Archive this employee record? Its history will be retained."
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
                @endcan
            @endif
            @can('employees.print')
                <a href="{{ route('employees.print', $employee) }}" target="_blank" rel="noopener" class="btn btn-quiet">Print profile</a>
            @endcan
        </div>
    </div>

    <section class="rounded-2xl border border-slate-200 bg-white p-6 sm:p-8">
        <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-100 pb-5">
            <div class="flex items-center gap-4">
                @if ($canViewPhoto && $employee->photo_path)
                    <img src="{{ route('employees.photo.show', $employee) }}" alt="Photo of {{ $employee->full_name }}" class="size-20 rounded-xl object-cover">
                @endif
                <div>
                <p class="text-sm font-medium text-hazri-800">{{ $employee->employee_code }}</p>
                <h2 class="mt-1 text-2xl font-semibold tracking-tight">{{ $employee->full_name }}</h2>
                <p class="mt-1 text-sm text-slate-600">{{ $employee->designation->name }} · {{ $employee->branch->name }}</p>
                </div>
            </div>
            <div class="flex gap-2">
                <span class="rounded-full px-3 py-1 text-xs font-medium {{ $employee->status === 'active' ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-700' }}">{{ ucfirst($employee->status) }}</span>
                @if ($employee->archived_at)
                    <span class="rounded-full bg-amber-50 px-3 py-1 text-xs font-medium text-amber-800">Archived</span>
                @endif
            </div>
        </div>

        <div class="grid gap-8 pt-6 md:grid-cols-2">
            <section>
                <h3 class="text-sm font-semibold text-slate-900">Employment</h3>
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">Branch</dt><dd class="text-right font-medium text-slate-800">{{ $employee->branch->name }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">Department</dt><dd class="text-right font-medium text-slate-800">{{ $employee->department?->name ?? 'Not assigned' }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">Designation</dt><dd class="text-right font-medium text-slate-800">{{ $employee->designation->name }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">Employment type</dt><dd class="text-right font-medium text-slate-800">{{ $employee->employment_type }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">Joining date</dt><dd class="text-right font-medium text-slate-800">{{ $employee->joining_date->format('M j, Y') }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">Reporting manager</dt><dd class="text-right font-medium text-slate-800">{{ $employee->reportingManager?->full_name ?? 'Not assigned' }}</dd></div>
                </dl>
            </section>

            <section>
                <h3 class="text-sm font-semibold text-slate-900">Personal contact</h3>
                @if ($canViewSensitive)
                    <dl class="mt-4 space-y-3 text-sm">
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">Email</dt><dd class="break-all text-right font-medium text-slate-800">{{ $employee->email ?? 'Not provided' }}</dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">Phone</dt><dd class="text-right font-medium text-slate-800">{{ $employee->phone ?? 'Not provided' }}</dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">Address</dt><dd class="max-w-xs text-right font-medium text-slate-800">{{ $employee->address ?? 'Not provided' }}</dd></div>
                    </dl>
                    <h4 class="mt-6 text-sm font-medium text-slate-800">Emergency contact</h4>
                    <dl class="mt-3 space-y-3 text-sm">
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">Name</dt><dd class="text-right font-medium text-slate-800">{{ $employee->emergency_contact_name ?? 'Not provided' }}</dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">Phone</dt><dd class="text-right font-medium text-slate-800">{{ $employee->emergency_contact_phone ?? 'Not provided' }}</dd></div>
                    </dl>
                @else
                    <p class="mt-4 rounded-lg bg-slate-50 px-4 py-3 text-sm leading-6 text-slate-600">Personal contact and emergency details are restricted. Access to these fields is logged.</p>
                @endif
            </section>
        </div>

        @if ($canManagePhoto && ! $employee->archived_at)
            <form method="POST" action="{{ route('employees.photo.store', $employee) }}" enctype="multipart/form-data" class="mt-8 border-t border-slate-100 pt-5">
                @csrf
                <label for="employee-photo" class="block text-sm font-medium text-slate-700">Employee photo (JPG/PNG, max 5 MB)</label>
                <div class="mt-2 flex flex-wrap items-center gap-3">
                    <input id="employee-photo" type="file" name="photo" accept=".jpg,.jpeg,.png" required class="block max-w-full text-sm text-slate-600">
                    <button type="submit" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Upload photo</button>
                </div>
                @error('photo')
                    <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
                @enderror
            </form>
        @endif

        @if ($employee->archived_at)
            <p class="mt-8 border-t border-slate-100 pt-4 text-xs text-slate-500">Archived {{ $employee->archived_at->format('M j, Y g:i A') }}. The record is retained for historical reference.</p>
        @endif
    </section>

    @if ($canOffboard && ! $employee->archived_at && $employee->status === 'active')
        <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-6 sm:p-8">
            <h2 class="text-lg font-semibold text-slate-900">Offboard employee</h2>
            <p class="mt-1 text-sm text-slate-600">This records an exit reason and last working day. Any explicitly linked sign-in account is disabled and unassigned from branches.</p>
            <form method="POST" action="{{ route('employees.offboard', $employee) }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                @csrf
                <label class="text-sm font-medium text-slate-700">Exit type
                    <select name="exit_type" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                        <option value="">Select an exit type</option>
                        @foreach (['resignation' => 'Resignation', 'termination' => 'Termination', 'retirement' => 'Retirement', 'other' => 'Other'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('exit_type') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('exit_type') <span class="mt-1 block text-xs text-red-700">{{ $message }}</span> @enderror
                </label>
                <label class="text-sm font-medium text-slate-700">Last working day
                    <input type="date" name="last_working_day" max="{{ today()->format('Y-m-d') }}" min="{{ $employee->joining_date->format('Y-m-d') }}" required value="{{ old('last_working_day') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                    @error('last_working_day') <span class="mt-1 block text-xs text-red-700">{{ $message }}</span> @enderror
                </label>
                <label class="text-sm font-medium text-slate-700 sm:col-span-2">Reason
                    <textarea name="reason" rows="3" maxlength="5000" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">{{ old('reason') }}</textarea>
                    @error('reason') <span class="mt-1 block text-xs text-red-700">{{ $message }}</span> @enderror
                </label>
                <div class="sm:col-span-2">
                    <button type="submit" class="rounded-lg border border-red-200 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50" onclick="return confirm('Offboard this employee? Their record and history will be retained.');">Record offboarding</button>
                </div>
            </form>
        </section>
    @endif

    @if ($canRehire)
        <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-6 sm:p-8">
            <h2 class="text-lg font-semibold text-slate-900">Rehire with existing employee identity</h2>
            <p class="mt-1 text-sm text-slate-600">This creates a new employment history event. A linked sign-in account remains disabled until separately reviewed.</p>
            <form method="POST" action="{{ route('employees.rehire', $employee) }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                @csrf
                <label class="text-sm font-medium text-slate-700">New joining date
                    <input type="date" name="joining_date" min="{{ $lastWorkingDay }}" required value="{{ old('joining_date') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                    @error('joining_date') <span class="mt-1 block text-xs text-red-700">{{ $message }}</span> @enderror
                </label>
                <label class="text-sm font-medium text-slate-700">Employment type
                    <input name="employment_type" required maxlength="64" value="{{ old('employment_type', $employee->employment_type) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                    @error('employment_type') <span class="mt-1 block text-xs text-red-700">{{ $message }}</span> @enderror
                </label>
                <label class="text-sm font-medium text-slate-700">Branch
                    <select name="branch_id" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                        @foreach ($rehireBranches as $branch)
                            <option value="{{ $branch->id }}" @selected(old('branch_id', $employee->branch_id) == $branch->id)>{{ $branch->name }}</option>
                        @endforeach
                    </select>
                    @error('branch_id') <span class="mt-1 block text-xs text-red-700">{{ $message }}</span> @enderror
                </label>
                <label class="text-sm font-medium text-slate-700">Department
                    <select name="department_id" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                        <option value="">No department</option>
                        @foreach ($rehireDepartments as $department)
                            <option value="{{ $department->id }}" @selected(old('department_id', $employee->department_id) == $department->id)>{{ $department->name }} · {{ $department->branch->name }}</option>
                        @endforeach
                    </select>
                    @error('department_id') <span class="mt-1 block text-xs text-red-700">{{ $message }}</span> @enderror
                </label>
                <label class="text-sm font-medium text-slate-700">Designation
                    <select name="designation_id" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                        @foreach ($rehireDesignations as $designation)
                            <option value="{{ $designation->id }}" @selected(old('designation_id', $employee->designation_id) == $designation->id)>{{ $designation->name }}</option>
                        @endforeach
                    </select>
                    @error('designation_id') <span class="mt-1 block text-xs text-red-700">{{ $message }}</span> @enderror
                </label>
                <label class="text-sm font-medium text-slate-700">Reporting manager
                    <select name="reporting_manager_id" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                        <option value="">No reporting manager</option>
                        @foreach ($rehireManagers as $manager)
                            <option value="{{ $manager->id }}" @selected(old('reporting_manager_id', $employee->reporting_manager_id) == $manager->id)>{{ $manager->full_name }} · {{ $manager->branch->name }}</option>
                        @endforeach
                    </select>
                    @error('reporting_manager_id') <span class="mt-1 block text-xs text-red-700">{{ $message }}</span> @enderror
                </label>
                <div class="sm:col-span-2">
                    <button type="submit" class="rounded-lg bg-hazri-800 px-4 py-2 text-sm font-medium text-white hover:bg-hazri-800">Rehire employee</button>
                </div>
            </form>
        </section>
    @endif

    @if ($history !== null)
        <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-6 sm:p-8">
            <h2 class="text-lg font-semibold text-slate-900">Employment history</h2>
            @if ($history->isEmpty())
                <p class="mt-4 text-sm text-slate-600">No employment history has been recorded.</p>
            @else
                <ol class="mt-4 divide-y divide-slate-100">
                    @foreach ($history as $event)
                        <li class="py-4 first:pt-0">
                            <div class="flex flex-wrap justify-between gap-2">
                                <p class="text-sm font-semibold text-slate-900">{{ ucwords(str_replace('_', ' ', $event->event_type)) }}</p>
                                <p class="text-xs text-slate-500">{{ $event->effective_date->format('M j, Y') }} · {{ $event->actor?->name ?? 'Former user' }}</p>
                            </div>
                            @if ($event->event_type === 'offboarded')
                                <p class="mt-1 text-sm text-slate-700">{{ ucfirst($event->details['exit_type']) }}: {{ $event->details['reason'] }}</p>
                            @endif
                        </li>
                    @endforeach
                </ol>
                <div class="mt-4">{{ $history->links() }}</div>
            @endif
        </section>
    @endif

    @if ($canViewSalary || $canManageSalary)
        <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-6 sm:p-8">
            <h2 class="text-lg font-semibold text-slate-900">Salary and allowances</h2>
            @if ($canViewSalary)
                @if ($compensationRecords->isEmpty())
                    <p class="mt-3 text-sm text-slate-600">No compensation history has been recorded.</p>
                @else
                    <ol class="mt-4 divide-y divide-slate-100">
                        @foreach ($compensationRecords as $compensation)
                            <li class="py-3 first:pt-0">
                                <p class="font-medium">{{ $compensation->currency_code }} {{ number_format((float) $compensation->basic_salary, 2) }} basic salary</p>
                                <p class="mt-1 text-xs text-slate-500">{{ $compensation->effective_from->format('M j, Y') }} – {{ $compensation->effective_until?->format('M j, Y') ?? 'Current' }}</p>
                                @if ($compensation->allowances !== [])
                                    <ul class="mt-2 list-inside list-disc text-sm text-slate-700">
                                        @foreach ($compensation->allowances as $allowance)
                                            <li>{{ $allowance['name'] }}: {{ $compensation->currency_code }} {{ number_format((float) $allowance['amount'], 2) }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                @endif
            @endif

            @if ($canManageSalary)
                <form method="POST" action="{{ route('employees.compensation.store', $employee) }}" class="mt-5 rounded-xl bg-slate-50 p-4">
                    @csrf
                    <h3 class="font-medium">Add effective-dated compensation</h3>
                    <div class="mt-3 grid gap-3 sm:grid-cols-3">
                        <label class="text-sm font-medium text-slate-700">Basic salary
                            <input name="basic_salary" type="number" min="0.01" step="0.01" required value="{{ old('basic_salary') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            @error('basic_salary')<span class="mt-1 block text-xs text-red-700">{{ $message }}</span>@enderror
                        </label>
                        <label class="text-sm font-medium text-slate-700">Currency code
                            <input name="currency_code" minlength="3" maxlength="3" required placeholder="ISO code" value="{{ old('currency_code') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            @error('currency_code')<span class="mt-1 block text-xs text-red-700">{{ $message }}</span>@enderror
                        </label>
                        <label class="text-sm font-medium text-slate-700">Effective from
                            <input name="effective_from" type="date" required value="{{ old('effective_from', today()->format('Y-m-d')) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            @error('effective_from')<span class="mt-1 block text-xs text-red-700">{{ $message }}</span>@enderror
                        </label>
                    </div>
                    <fieldset class="mt-4">
                        <legend class="text-sm font-medium text-slate-700">Allowances <span class="font-normal text-slate-500">(optional; define approved types and amounts)</span></legend>
                        <div class="mt-2 grid gap-2 sm:grid-cols-2">
                            @for ($allowanceIndex = 0; $allowanceIndex < 5; $allowanceIndex++)
                                <div class="grid grid-cols-2 gap-2">
                                    <input name="allowances[{{ $allowanceIndex }}][name]" maxlength="100" placeholder="Allowance name" value="{{ old("allowances.{$allowanceIndex}.name") }}" class="rounded-lg border-slate-300 text-sm">
                                    <input name="allowances[{{ $allowanceIndex }}][amount]" type="number" min="0" step="0.01" placeholder="Amount" value="{{ old("allowances.{$allowanceIndex}.amount") }}" class="rounded-lg border-slate-300 text-sm">
                                </div>
                            @endfor
                        </div>
                        @error('allowances.*.name')<span class="mt-1 block text-xs text-red-700">{{ $message }}</span>@enderror
                        @error('allowances.*.amount')<span class="mt-1 block text-xs text-red-700">{{ $message }}</span>@enderror
                    </fieldset>
                    <button class="mt-4 rounded-lg bg-hazri-800 px-4 py-2 text-sm font-medium text-white hover:bg-hazri-800">Save compensation</button>
                </form>
            @endif
        </section>
    @endif

    @if ($canViewBank || $canManageBank)
        <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-6 sm:p-8">
            <h2 class="text-lg font-semibold text-slate-900">Bank details</h2>
            @if ($canViewBank)
                @if ($bankDetails->isEmpty())
                    <p class="mt-3 text-sm text-slate-600">No bank details have been recorded.</p>
                @else
                    <ol class="mt-4 divide-y divide-slate-100">
                        @foreach ($bankDetails as $bankDetail)
                            <li class="py-3 first:pt-0">
                                <p class="font-medium">{{ $bankDetail->bank_name }} · {{ $bankDetail->account_holder }}</p>
                                <p class="mt-1 text-sm text-slate-700">Account: {{ $bankDetail->account_number }}{{ $bankDetail->iban ? ' · IBAN: '.$bankDetail->iban : '' }}</p>
                                <p class="mt-1 text-xs text-slate-500">{{ $bankDetail->effective_from->format('M j, Y') }} – {{ $bankDetail->effective_until?->format('M j, Y') ?? 'Current' }}</p>
                            </li>
                        @endforeach
                    </ol>
                @endif
            @endif
            @if ($canManageBank)
                <form method="POST" action="{{ route('employees.bank-details.store', $employee) }}" class="mt-5 grid gap-3 rounded-xl bg-slate-50 p-4 sm:grid-cols-2">
                    @csrf
                    <h3 class="font-medium sm:col-span-2">Add effective-dated bank details</h3>
                    <label class="text-sm font-medium text-slate-700">Bank name<input name="bank_name" maxlength="255" required value="{{ old('bank_name') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">@error('bank_name')<span class="mt-1 block text-xs text-red-700">{{ $message }}</span>@enderror</label>
                    <label class="text-sm font-medium text-slate-700">Account holder<input name="account_holder" maxlength="255" required value="{{ old('account_holder') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">@error('account_holder')<span class="mt-1 block text-xs text-red-700">{{ $message }}</span>@enderror</label>
                    <label class="text-sm font-medium text-slate-700">Account number<input name="account_number" maxlength="100" required value="{{ old('account_number') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">@error('account_number')<span class="mt-1 block text-xs text-red-700">{{ $message }}</span>@enderror</label>
                    <label class="text-sm font-medium text-slate-700">IBAN <span class="font-normal text-slate-500">(optional)</span><input name="iban" maxlength="100" value="{{ old('iban') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">@error('iban')<span class="mt-1 block text-xs text-red-700">{{ $message }}</span>@enderror</label>
                    <label class="text-sm font-medium text-slate-700">Effective from<input name="effective_from" type="date" required value="{{ old('effective_from', today()->format('Y-m-d')) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">@error('effective_from')<span class="mt-1 block text-xs text-red-700">{{ $message }}</span>@enderror</label>
                    <div class="sm:col-span-2"><button class="rounded-lg bg-hazri-800 px-4 py-2 text-sm font-medium text-white hover:bg-hazri-800">Save bank details</button></div>
                </form>
            @endif
        </section>
    @endif

    @if ($documents !== null)
        <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-6 sm:p-8">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h2 class="text-lg font-semibold text-slate-900">Employee documents</h2>
                    <p class="mt-1 text-sm text-slate-600">Private files are only available to authorized users in this employee’s branch scope.</p>
                </div>
                @if (! $employee->archived_at)
                    @can('employees.documents.manage')
                        <form method="POST" action="{{ route('employees.documents.store', $employee) }}" enctype="multipart/form-data" class="w-full rounded-xl bg-slate-50 p-4 sm:max-w-xl">
                            @csrf
                            <div class="grid gap-3 sm:grid-cols-2">
                                <label class="text-sm font-medium text-slate-700">
                                    Category
                                    <input type="text" name="category" maxlength="64" required value="{{ old('category') }}" class="mt-1 block w-full rounded-lg border-slate-300 text-sm focus:border-hazri-700 focus:ring-hazri-700" placeholder="Employment">
                                    @error('category')
                                        <span class="mt-1 block text-xs text-red-700">{{ $message }}</span>
                                    @enderror
                                </label>
                                <label class="text-sm font-medium text-slate-700">
                                    File (PDF, JPG or PNG; max 10 MB)
                                    <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png" required class="mt-1 block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-white file:px-3 file:py-2 file:text-sm file:font-medium file:text-slate-700">
                                    @error('file')
                                        <span class="mt-1 block text-xs text-red-700">{{ $message }}</span>
                                    @enderror
                                </label>
                            </div>
                            <button type="submit" class="mt-3 rounded-lg bg-hazri-800 px-4 py-2 text-sm font-medium text-white hover:bg-hazri-800">Upload document</button>
                        </form>
                    @endcan
                @endif
            </div>

            @if ($documents->isEmpty())
                <p class="mt-5 rounded-lg bg-slate-50 px-4 py-3 text-sm text-slate-600">No active documents are stored for this employee.</p>
            @else
                <ul class="mt-5 divide-y divide-slate-100">
                    @foreach ($documents as $document)
                        <li class="flex flex-wrap items-center justify-between gap-3 py-4 first:pt-0">
                            <div class="min-w-0">
                                <p class="break-all text-sm font-medium text-slate-900">{{ $document->original_name }}</p>
                                <p class="mt-1 text-xs text-slate-500">
                                    {{ $document->category }} · {{ number_format($document->size_bytes / 1024, 0) }} KB ·
                                    Uploaded {{ $document->created_at->format('M j, Y') }} by {{ $document->uploader?->name ?? 'Former user' }}
                                </p>
                            </div>
                            <div class="flex gap-3">
                                <a href="{{ route('employees.documents.download', [$employee, $document]) }}" class="text-sm font-medium text-hazri-800 hover:text-ink">Download</a>
                                @can('employees.documents.archive')
                                    <form method="POST" action="{{ route('employees.documents.archive', [$employee, $document]) }}" onsubmit="return confirm('Archive this document? Its history will be retained.');">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="text-sm font-medium text-red-700 hover:text-red-900">Archive</button>
                                    </form>
                                @endcan
                            </div>
                        </li>
                    @endforeach
                </ul>
                <div class="mt-4">{{ $documents->links() }}</div>
            @endif
        </section>
    @endif
@endsection
