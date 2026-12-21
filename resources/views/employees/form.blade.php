@extends('layouts.app')

@section('title', $isEditing ? 'Edit employee' : 'Add employee')
@section('heading', $isEditing ? 'Edit employee' : 'Add employee')

@section('content')
    @php
        $field = fn (string $name) => \App\Support\FieldState::attributes($errors, $name);
    @endphp

    <div class="mb-5">
        <a href="{{ $isEditing ? route('employees.show', $employee) : route('employees.index') }}" class="text-sm font-medium text-hazri-800 hover:text-ink">← {{ $isEditing ? 'Back to employee' : 'Back to directory' }}</a>
    </div>

    @if ($errors->any())
        <div role="alert" class="mb-5 max-w-4xl rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <ul class="list-inside list-disc space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ $isEditing ? route('employees.update', $employee) : route('employees.store') }}" class="max-w-4xl space-y-5">
        @csrf
        @if ($isEditing) @method('PUT') @endif

        <section class="rounded-xl border border-rule bg-white p-5 sm:p-6">
            <h2 class="text-base font-semibold text-ink">Personal details</h2>
            <p class="mt-1 text-sm text-ink-soft">Personal contact details are visible only to users with sensitive employee access.</p>
            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="employee-code" class="mb-1.5 block text-sm font-medium text-ink">Employee ID</label>
                    <input id="employee-code" name="employee_code" value="{{ old('employee_code', $employee->employee_code) }}" required maxlength="64" autocomplete="off"
                        {!! $field('employee_code') !!} class="w-full rounded-lg border-slate-300 text-sm">
                    <x-field-error name="employee_code" />
                </div>
                <div>
                    <label for="full-name" class="mb-1.5 block text-sm font-medium text-ink">Full name</label>
                    <input id="full-name" name="full_name" value="{{ old('full_name', $employee->full_name) }}" required maxlength="255" autocomplete="name"
                        {!! $field('full_name') !!} class="w-full rounded-lg border-slate-300 text-sm">
                    <x-field-error name="full_name" />
                </div>
                @if ($canViewSensitive)
                    <div>
                        <label for="email" class="mb-1.5 block text-sm font-medium text-ink">Personal email <span class="font-normal text-ink-soft">(optional)</span></label>
                        <input id="email" name="email" type="email" value="{{ old('email', $employee->email) }}" maxlength="255" autocomplete="email"
                            {!! $field('email') !!} class="w-full rounded-lg border-slate-300 text-sm">
                        <x-field-error name="email" />
                    </div>
                    <div>
                        <label for="phone" class="mb-1.5 block text-sm font-medium text-ink">Phone <span class="font-normal text-ink-soft">(optional)</span></label>
                        <input id="phone" name="phone" value="{{ old('phone', $employee->phone) }}" maxlength="32" autocomplete="tel"
                            {!! $field('phone') !!} class="w-full rounded-lg border-slate-300 text-sm">
                        <x-field-error name="phone" />
                    </div>
                    <div class="sm:col-span-2">
                        <label for="address" class="mb-1.5 block text-sm font-medium text-ink">Address <span class="font-normal text-ink-soft">(optional)</span></label>
                        <textarea id="address" name="address" rows="2" maxlength="5000" autocomplete="street-address"
                            {!! $field('address') !!} class="w-full rounded-lg border-slate-300 text-sm">{{ old('address', $employee->address) }}</textarea>
                        <x-field-error name="address" />
                    </div>
                @else
                    <p class="sm:col-span-2 rounded-lg border border-rule bg-paper px-4 py-3 text-sm text-ink-soft">Personal contact fields are restricted. Access to these fields requires separate permission.</p>
                @endif
            </div>
        </section>

        @if ($canViewSensitive)
            <section class="rounded-xl border border-rule bg-white p-5 sm:p-6">
                <h2 class="text-base font-semibold text-ink">Emergency contact</h2>
                <div class="mt-5 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="emergency-name" class="mb-1.5 block text-sm font-medium text-ink">Contact name <span class="font-normal text-ink-soft">(optional)</span></label>
                        <input id="emergency-name" name="emergency_contact_name" value="{{ old('emergency_contact_name', $employee->emergency_contact_name) }}" maxlength="255"
                            class="w-full rounded-lg border-slate-300 text-sm">
                    </div>
                    <div>
                        <label for="emergency-phone" class="mb-1.5 block text-sm font-medium text-ink">Contact phone <span class="font-normal text-ink-soft">(optional)</span></label>
                        <input id="emergency-phone" name="emergency_contact_phone" value="{{ old('emergency_contact_phone', $employee->emergency_contact_phone) }}" maxlength="32"
                            class="w-full rounded-lg border-slate-300 text-sm">
                    </div>
                </div>
            </section>
        @endif

        <section class="rounded-xl border border-rule bg-white p-5 sm:p-6">
            <h2 class="text-base font-semibold text-ink">Employment details</h2>
            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="joining-date" class="mb-1.5 block text-sm font-medium text-ink">Joining date</label>
                    <input id="joining-date" name="joining_date" type="date" value="{{ old('joining_date', $employee->joining_date?->format('Y-m-d')) }}" required
                        {!! $field('joining_date') !!} class="w-full rounded-lg border-slate-300 text-sm">
                    <x-field-error name="joining_date" />
                </div>
                <div>
                    <label for="employment-type" class="mb-1.5 block text-sm font-medium text-ink">Employment type</label>
                    <input id="employment-type" name="employment_type" list="form-employment-types" value="{{ old('employment_type', $employee->employment_type ?: 'Full-time') }}" required maxlength="64" placeholder="e.g. Full-time, Contract"
                        {!! $field('employment_type') !!} class="w-full rounded-lg border-slate-300 text-sm">
                    <datalist id="form-employment-types">
                        <option value="Full-time">
                        <option value="Part-time">
                        <option value="Contract">
                        <option value="Intern">
                    </datalist>
                    <x-field-error name="employment_type" />
                </div>
                @if ($canManageLinkedAccount)
                    <div class="sm:col-span-2">
                        <label for="linked-user" class="mb-1.5 block text-sm font-medium text-ink">Linked sign-in account <span class="font-normal text-ink-soft">(optional)</span></label>
                        <select id="linked-user" name="user_id" {!! $field('user_id') !!} class="w-full rounded-lg border-slate-300 text-sm">
                            <option value="">No linked account</option>
                            @foreach ($accounts as $account)
                                <option value="{{ $account->id }}" @selected(old('user_id', $employee->user_id) == $account->id)>
                                    {{ $account->name }} · {{ $account->email }}{{ $account->is_active ? '' : ' (inactive)' }}
                                </option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-ink-soft">Linking does not grant access. Offboarding disables this account and removes its branch access.</p>
                        <x-field-error name="user_id" />
                    </div>
                @endif
                <div>
                    <label for="branch" class="mb-1.5 block text-sm font-medium text-ink">Branch</label>
                    <select id="branch" name="branch_id" required {!! $field('branch_id') !!} class="w-full rounded-lg border-slate-300 text-sm">
                        <option value="">Select a branch</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}" @selected(old('branch_id', $employee->branch_id) == $branch->id)>{{ $branch->name }} ({{ $branch->code }})</option>
                        @endforeach
                    </select>
                    <x-field-error name="branch_id" />
                    @if ($branches->isEmpty())
                        <p class="mt-1 text-sm text-amber-800">No branch is available. Ask an administrator to set up your assigned branch.</p>
                    @endif
                </div>
                <div>
                    <label for="department" class="mb-1.5 block text-sm font-medium text-ink">Department <span class="font-normal text-ink-soft">(optional)</span></label>
                    <select id="department" name="department_id" {!! $field('department_id') !!} class="w-full rounded-lg border-slate-300 text-sm">
                        <option value="">No department</option>
                        @foreach ($departments as $department)
                            <option value="{{ $department->id }}" @selected(old('department_id', $employee->department_id) == $department->id)>{{ $department->name }} · {{ $department->branch->name }}</option>
                        @endforeach
                    </select>
                    <x-field-error name="department_id" />
                </div>
                <div>
                    <label for="designation" class="mb-1.5 block text-sm font-medium text-ink">Designation</label>
                    <select id="designation" name="designation_id" required {!! $field('designation_id') !!} class="w-full rounded-lg border-slate-300 text-sm">
                        <option value="">Select a designation</option>
                        @foreach ($designations as $designation)
                            <option value="{{ $designation->id }}" @selected(old('designation_id', $employee->designation_id) == $designation->id)>{{ $designation->name }}</option>
                        @endforeach
                    </select>
                    <x-field-error name="designation_id" />
                </div>
                <div>
                    <label for="manager" class="mb-1.5 block text-sm font-medium text-ink">Reporting manager <span class="font-normal text-ink-soft">(optional)</span></label>
                    <select id="manager" name="reporting_manager_id" {!! $field('reporting_manager_id') !!} class="w-full rounded-lg border-slate-300 text-sm">
                        <option value="">No reporting manager</option>
                        @foreach ($managers as $manager)
                            <option value="{{ $manager->id }}" @selected(old('reporting_manager_id', $employee->reporting_manager_id) == $manager->id)>{{ $manager->full_name }} · {{ $manager->branch->name }}</option>
                        @endforeach
                    </select>
                    <x-field-error name="reporting_manager_id" />
                </div>
            </div>
        </section>

        @if (! $isEditing)
            @can('employees.salary.manage')
                <section class="rounded-xl border border-rule bg-white p-5">
                    <h2 class="text-base font-semibold text-ink">Initial compensation</h2>
                    <p class="mt-0.5 text-xs text-ink-soft">Optional. Set the employee's starting basic salary now, or add compensation records later from their profile.</p>
                    <div class="mt-4 grid gap-4 md:grid-cols-3">
                        <div>
                            <label for="basic_salary" class="block text-sm font-medium text-ink">Basic salary</label>
                            <input id="basic_salary" name="basic_salary" type="number" step="0.01" min="0" value="{{ old('basic_salary') }}" placeholder="e.g. 85000" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            @error('basic_salary') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="currency_code" class="block text-sm font-medium text-ink">Currency</label>
                            <input id="currency_code" name="currency_code" type="text" maxlength="3" value="{{ old('currency_code', 'PKR') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm uppercase">
                            @error('currency_code') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="salary_effective_from" class="block text-sm font-medium text-ink">Effective from</label>
                            <input id="salary_effective_from" name="salary_effective_from" type="date" value="{{ old('salary_effective_from') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            <p class="mt-1 text-xs text-ink-soft">Defaults to joining date if left blank.</p>
                            @error('salary_effective_from') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </section>
            @endcan
        @endif

        <div class="flex flex-wrap gap-2">
            <button type="submit" class="btn btn-primary">
                {{ $isEditing ? 'Save employee' : 'Create employee' }}
            </button>
            <a href="{{ $isEditing ? route('employees.show', $employee) : route('employees.index') }}" class="btn btn-quiet">Cancel</a>
        </div>
    </form>
@endsection
