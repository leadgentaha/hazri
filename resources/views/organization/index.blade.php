@extends('layouts.app')

@section('title', 'Organization')
@section('heading', 'Organization structure')

@section('content')
    @if (session('status'))
        <div role="status" class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ session('status') }}
        </div>
    @endif
    @if ($errors->any())
        <div role="alert" class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            {{ $errors->first() }}
        </div>
    @endif

    <div class="grid gap-6 xl:grid-cols-3">
        <section class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-6">
            <h2 class="text-lg font-semibold">Branches</h2>
            <p class="mt-1 text-sm text-slate-600">Create branch locations and access scopes.</p>
            <form method="POST" action="{{ route('organization.branches.store') }}" class="mt-5 space-y-3">
                @csrf
                <div>
                    <label for="branch-code" class="mb-1 block text-sm font-medium text-slate-700">Branch code</label>
                    <input id="branch-code" name="code" value="{{ old('code') }}" required maxlength="32" autocomplete="off"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-hazri-600 focus:outline-none focus:ring-2 focus:ring-hazri-100">
                </div>
                <div>
                    <label for="branch-name" class="mb-1 block text-sm font-medium text-slate-700">Branch name</label>
                    <input id="branch-name" name="name" value="{{ old('name') }}" required maxlength="255"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-hazri-600 focus:outline-none focus:ring-2 focus:ring-hazri-100">
                </div>
                <div>
                    <label for="branch-phone" class="mb-1 block text-sm font-medium text-slate-700">Phone <span class="font-normal text-slate-500">(optional)</span></label>
                    <input id="branch-phone" name="phone" value="{{ old('phone') }}" maxlength="32"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-hazri-600 focus:outline-none focus:ring-2 focus:ring-hazri-100">
                </div>
                <div>
                    <label for="branch-address" class="mb-1 block text-sm font-medium text-slate-700">Address <span class="font-normal text-slate-500">(optional)</span></label>
                    <textarea id="branch-address" name="address" rows="2" maxlength="5000"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-hazri-600 focus:outline-none focus:ring-2 focus:ring-hazri-100">{{ old('address') }}</textarea>
                </div>
                <button type="submit" class="w-full rounded-lg bg-hazri-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-hazri-800">Add branch</button>
            </form>

            <div class="mt-6 border-t border-slate-100 pt-4">
                <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Existing branches</h3>
                <ul class="mt-3 divide-y divide-slate-100">
                    @forelse ($branches as $branch)
                    <li class="py-3">
                        <p class="mb-2 text-xs text-slate-500">{{ $branch->departments_count }} departments · {{ $branch->is_active ? 'Active' : 'Inactive' }}</p>
                        <form method="POST" action="{{ route('organization.branches.update', $branch) }}" class="space-y-2">
                            @csrf
                            @method('PATCH')
                            <div class="grid gap-2 sm:grid-cols-2">
                                <label class="text-xs font-medium text-slate-600">Code
                                    <input name="code" value="{{ $branch->code }}" required maxlength="32" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                                </label>
                                <label class="text-xs font-medium text-slate-600">Name
                                    <input name="name" value="{{ $branch->name }}" required maxlength="255" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                                </label>
                                <label class="text-xs font-medium text-slate-600">Phone
                                    <input name="phone" value="{{ $branch->phone }}" maxlength="32" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                                </label>
                                <label class="text-xs font-medium text-slate-600">Address
                                    <input name="address" value="{{ $branch->address }}" maxlength="5000" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                                </label>
                            </div>
                            <button type="submit" class="text-sm font-medium text-hazri-800 hover:text-ink">Save branch</button>
                        </form>
                        <form method="POST" action="{{ route('organization.branches.status', $branch) }}" onsubmit="return confirm('Change this branch status? Existing employee history will be retained.');" class="mt-2">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="is_active" value="{{ $branch->is_active ? 0 : 1 }}">
                            <button type="submit" class="text-sm font-medium text-slate-600 hover:text-slate-900">{{ $branch->is_active ? 'Deactivate branch' : 'Activate branch' }}</button>
                        </form>
                        </li>
                    @empty
                        <li class="py-3 text-sm text-slate-500">No branches created yet.</li>
                    @endforelse
                </ul>
                {{ $branches->links() }}
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-6">
            <h2 class="text-lg font-semibold">Departments</h2>
            <p class="mt-1 text-sm text-slate-600">Departments belong to one branch.</p>
            <form method="POST" action="{{ route('organization.departments.store') }}" class="mt-5 space-y-3">
                @csrf
                <div>
                    <label for="department-branch" class="mb-1 block text-sm font-medium text-slate-700">Branch</label>
                    <select id="department-branch" name="branch_id" required
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-hazri-600 focus:outline-none focus:ring-2 focus:ring-hazri-100">
                        <option value="">Select a branch</option>
                        @foreach ($activeBranches as $branch)
                            <option value="{{ $branch->id }}" @selected(old('branch_id') == $branch->id)>{{ $branch->name }} ({{ $branch->code }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="department-name" class="mb-1 block text-sm font-medium text-slate-700">Department name</label>
                    <input id="department-name" name="name" value="{{ old('name') }}" required maxlength="255"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-hazri-600 focus:outline-none focus:ring-2 focus:ring-hazri-100">
                </div>
                <button type="submit" class="w-full rounded-lg bg-hazri-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-hazri-800">Add department</button>
            </form>

            <div class="mt-6 border-t border-slate-100 pt-4">
                <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Existing departments</h3>
                <ul class="mt-3 divide-y divide-slate-100">
                    @forelse ($departments as $department)
                    <li class="py-3">
                        <p class="mb-2 text-xs text-slate-500">{{ $department->branch->name }} · {{ $department->is_active ? 'Active' : 'Inactive' }}</p>
                        <form method="POST" action="{{ route('organization.departments.update', $department) }}" class="flex items-end gap-2">
                            @csrf
                            @method('PATCH')
                            <label class="flex-1 text-xs font-medium text-slate-600">Department name
                                <input name="name" value="{{ $department->name }}" required maxlength="255" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            </label>
                            <button type="submit" class="text-sm font-medium text-hazri-800 hover:text-ink">Save</button>
                        </form>
                        <form method="POST" action="{{ route('organization.departments.status', $department) }}" onsubmit="return confirm('Change this department status? Existing employee history will be retained.');" class="mt-2">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="is_active" value="{{ $department->is_active ? 0 : 1 }}">
                            <button type="submit" class="text-sm font-medium text-slate-600 hover:text-slate-900">{{ $department->is_active ? 'Deactivate department' : 'Activate department' }}</button>
                        </form>
                        </li>
                    @empty
                        <li class="py-3 text-sm text-slate-500">No departments created yet.</li>
                    @endforelse
                </ul>
                {{ $departments->links() }}
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-6">
            <h2 class="text-lg font-semibold">Designations</h2>
            <p class="mt-1 text-sm text-slate-600">Job titles are shared across branches.</p>
            <form method="POST" action="{{ route('organization.designations.store') }}" class="mt-5 space-y-3">
                @csrf
                <div>
                    <label for="designation-name" class="mb-1 block text-sm font-medium text-slate-700">Designation name</label>
                    <input id="designation-name" name="name" value="{{ old('name') }}" required maxlength="255"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-hazri-600 focus:outline-none focus:ring-2 focus:ring-hazri-100">
                </div>
                <button type="submit" class="w-full rounded-lg bg-hazri-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-hazri-800">Add designation</button>
            </form>

            <div class="mt-6 border-t border-slate-100 pt-4">
                <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Existing designations</h3>
                <ul class="mt-3 divide-y divide-slate-100">
                    @forelse ($designations as $designation)
                    <li class="py-3">
                        <p class="mb-2 text-xs text-slate-500">{{ $designation->employees_count }} employees · {{ $designation->is_active ? 'Active' : 'Inactive' }}</p>
                        <form method="POST" action="{{ route('organization.designations.update', $designation) }}" class="flex items-end gap-2">
                            @csrf
                            @method('PATCH')
                            <label class="flex-1 text-xs font-medium text-slate-600">Designation name
                                <input name="name" value="{{ $designation->name }}" required maxlength="255" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            </label>
                            <button type="submit" class="text-sm font-medium text-hazri-800 hover:text-ink">Save</button>
                        </form>
                        <form method="POST" action="{{ route('organization.designations.status', $designation) }}" onsubmit="return confirm('Change this designation status? Existing employee history will be retained.');" class="mt-2">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="is_active" value="{{ $designation->is_active ? 0 : 1 }}">
                            <button type="submit" class="text-sm font-medium text-slate-600 hover:text-slate-900">{{ $designation->is_active ? 'Deactivate designation' : 'Activate designation' }}</button>
                        </form>
                        </li>
                    @empty
                        <li class="py-3 text-sm text-slate-500">No designations created yet.</li>
                    @endforelse
                </ul>
                {{ $designations->links() }}
            </div>
        </section>
    </div>
@endsection
