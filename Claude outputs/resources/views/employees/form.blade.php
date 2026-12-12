@extends('layouts.app')

@section('title', $isEditing ? 'Edit employee' : 'Add employee')
@section('heading', $isEditing ? 'Edit employee' : 'Add employee')

@section('content')
    <div class="mb-6">
        <a href="{{ $isEditing ? route('employees.show', $employee) : route('employees.index') }}" class="text-sm font-medium text-hazri-800 hover:text-ink">← {{ $isEditing ? 'Back to employee' : 'Back to directory' }}</a>
    </div>

    @if ($errors->any())
        <div role="alert" class="mb-5 max-w-4xl rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <ul class="list-inside list-disc space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ $isEditing ? route('employees.update', $employee) : route('employees.store') }}" class="max-w-4xl space-y-6">
        @csrf
        @if ($isEditing) @method('PUT') @endif

        <section class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-7">
            <h2 class="text-base font-semibold">Personal details</h2>
            <p class="mt-1 text-sm text-slate-600">Personal contact details are visible only to users with sensitive employee access.</p>
            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="employee-code" class="mb-1.5 block text-sm font-medium text-slate-700">Employee ID</label>
                    <input id="employee-code" name="employee_code" value="{{ old('employee_code', $employee->employee_code) }}" required maxlength="64" autocomplete="off"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-hazri-600 focus:outline-none focus:ring-2 focus:ring-hazri-100">
                    @error('employee_code') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="full-name" class="mb-1.5 block text-sm font-medium text-slate-700">Full name</label>
                    <input id="full-name" name="full_name" value="{{ old('full_name', $employee->full_name) }}" required maxlength="255" autocomplete="name"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-hazri-600 focus:outline-none focus:ring-2 focus:ring-hazri-100">
                    @error('full_name') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                @if ($canViewSensitive)
                    <div>
                    <label for="email" class="mb-1.5 block text-sm font-medium text-slate-700">Personal email <span class="font-normal text-slate-500">(optional)</span></label>
                    <input id="email" name="email" type="email" value="{{ old('email', $employee->email) }}" maxlength="255" autocomplete="email"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-hazri-600 focus:outline-none focus:ring-2 focus:ring-hazri-100">
                    @error('email') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="phone" class="mb-1.5 block text-sm font-medium text-slate-700">Phone <span class="font-normal text-slate-500">(optional)</span></label>
                    <input id="phone" name="phone" value="{{ old('phone', $employee->phone) }}" maxlength="32" autocomplete="tel"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-hazri-600 focus:outline-none focus:ring-2 focus:ring-hazri-100">
                    @error('phone') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="address" class="mb-1.5 block text-sm font-medium text-slate-700">Address <span class="font-normal text-slate-500">(optional)</span></label>
                    <textarea id="address" name="address" rows="2" maxlength="5000" autocomplete="street-address"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-hazri-600 focus:outline-none focus:ring-2 focus:ring-hazri-100">{{ old('address', $employee->address) }}</textarea>
                    @error('address') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                @else
                    <p class="sm:col-span-2 rounded-lg bg-slate-50 px-4 py-3 text-sm text-slate-600">Personal contact fields are restricted. Access to these fields requires separate permission.</p>
                @endif
            </div>
        </section>

        @if ($canViewSensitive)
            <section class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-7">
                <h2 class="text-base font-semibold">Emergency contact</h2>
                <div class="mt-5 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="emergency-name" class="mb-1.5 block text-sm font-medium text-slate-700">Contact name <span class="font-normal text-slate-500">(optional)</span></label>
                        <input id="emergency-name" name="emergency_contact_name" value="{{ old('emergency_contact_name', $employee->emergency_contact_name) }}" maxlength="255"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-hazri-600 focus:outline-none focus:ring-2 focus:ring-hazri-100">
                    </div>
                    <div>
                        <label for="emergency-phone" class="mb-1.5 block text-sm font-medium text-slate-700">Contact phone <span class="font-normal text-slate-500">(optional)</span></label>
                        <input id="emergency-phone" name="emergency_contact_phone" value="{{ old('emergency_contact_phone', $employee->emergency_contact_phone) }}" maxlength="32"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-hazri-600 focus:outline-none focus:ring-2 focus:ring-hazri-100">
                    </div>
                </div>
            </section>
        @endif

        <section class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-7">
            <h2 class="text-base font-semibold">Employment details</h2>
            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="joining-date" class="mb-1.5 block text-sm font-medium text-slate-700">Joining date</label>
                    <input id="joining-date" name="joining_date" type="date" value="{{ old('joining_date', $employee->joining_date?->format('Y-m-d')) }}" required
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-hazri-600 focus:outline-none focus:ring-2 focus:ring-hazri-100">
                    @error('joining_date') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="employment-type" class="mb-1.5 block text-sm font-medium text-slate-700">Employment type</label>
                    <input id="employment-type" name="employment_type" value="{{ old('employment_type', $employee->employment_type) }}" required maxlength="64" placeholder="e.g. Full-time, Contract"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-hazri-600 focus:outline-none focus:ring-2 focus:ring-hazri-100">
                    @error('employment_type') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                @if ($canManageLinkedAccount)
                    <div class="sm:col-span-2">
                        <label for="linked-user" class="mb-1.5 block text-sm font-medium text-slate-700">Linked sign-in account <span class="font-normal text-slate-500">(optional)</span></label>
                        <select id="linked-user" name="user_id" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm focus:border-hazri-600 focus:outline-none focus:ring-2 focus:ring-hazri-100">
                            <option value="">No linked account</option>
                            @foreach ($accounts as $account)
                                <option value="{{ $account->id }}" @selected(old('user_id', $employee->user_id) == $account->id)>
                                    {{ $account->name }} · {{ $account->email }}{{ $account->is_active ? '' : ' (inactive)' }}
                                </option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-slate-500">Linking does not grant access. Offboarding disables this account and removes its branch access.</p>
                        @error('user_id') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                    </div>
                @endif
                <div>
                    <label for="branch" class="mb-1.5 block text-sm font-medium text-slate-700">Branch</label>
                    <select id="branch" name="branch_id" required
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm focus:border-hazri-600 focus:outline-none focus:ring-2 focus:ring-hazri-100">
                        <option value="">Select a branch</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}" @selected(old('branch_id', $employee->branch_id) == $branch->id)>{{ $branch->name }} ({{ $branch->code }})</option>
                        @endforeach
                    </select>
                    @error('branch_id') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                    @if ($branches->isEmpty())
                        <p class="mt-1 text-sm text-amber-800">No branch is available. Ask an administrator to set up your assigned branch.</p>
                    @endif
                </div>
                <div>
                    <label for="department" class="mb-1.5 block text-sm font-medium text-slate-700">Department <span class="font-normal text-slate-500">(optional)</span></label>
                    <select id="department" name="department_id"
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm focus:border-hazri-600 focus:outline-none focus:ring-2 focus:ring-hazri-100">
                        <option value="">No department</option>
                        @foreach ($departments as $department)
                            <option value="{{ $department->id }}" @selected(old('department_id', $employee->department_id) == $department->id)>{{ $department->name }} · {{ $department->branch->name }}</option>
                        @endforeach
                    </select>
                    @error('department_id') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="designation" class="mb-1.5 block text-sm font-medium text-slate-700">Designation</label>
                    <select id="designation" name="designation_id" required
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm focus:border-hazri-600 focus:outline-none focus:ring-2 focus:ring-hazri-100">
                        <option value="">Select a designation</option>
                        @foreach ($designations as $designation)
                            <option value="{{ $designation->id }}" @selected(old('designation_id', $employee->designation_id) == $designation->id)>{{ $designation->name }}</option>
                        @endforeach
                    </select>
                    @error('designation_id') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="manager" class="mb-1.5 block text-sm font-medium text-slate-700">Reporting manager <span class="font-normal text-slate-500">(optional)</span></label>
                    <select id="manager" name="reporting_manager_id"
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm focus:border-hazri-600 focus:outline-none focus:ring-2 focus:ring-hazri-100">
                        <option value="">No reporting manager</option>
                        @foreach ($managers as $manager)
                            <option value="{{ $manager->id }}" @selected(old('reporting_manager_id', $employee->reporting_manager_id) == $manager->id)>{{ $manager->full_name }} · {{ $manager->branch->name }}</option>
                        @endforeach
                    </select>
                    @error('reporting_manager_id') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>

        <div class="flex flex-wrap gap-3">
            <button type="submit" class="rounded-lg bg-hazri-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-hazri-800">
                {{ $isEditing ? 'Save employee' : 'Create employee' }}
            </button>
            <a href="{{ $isEditing ? route('employees.show', $employee) : route('employees.index') }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50">Cancel</a>
        </div>
    </form>
@endsection
