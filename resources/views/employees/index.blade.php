@extends('layouts.app')

@section('title', 'Employees')
@section('heading', 'Employees')

@section('content')
    @if (session('status'))
        <div role="status" class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ session('status') }}
        </div>
    @endif
    @if ($errors->any())
        <div role="alert" class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $errors->first() }}</div>
    @endif

    <section class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-7">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
            <div>
                <h2 class="text-lg font-semibold">Staff directory</h2>
                <p class="mt-1 text-sm text-slate-600">Employee access is limited to your assigned branches.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @can('employees.export')
                    <a href="{{ route('employees.export', request()->query()) }}" class="inline-flex items-center justify-center rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50">Export CSV</a>
                @endcan
                @can('employees.import')
                    <a href="{{ route('employees.imports.create') }}" class="inline-flex items-center justify-center rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50">Import CSV</a>
                @endcan
                @can('employees.create')
                    <a href="{{ route('employees.create') }}" class="inline-flex items-center justify-center rounded-lg bg-hazri-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-hazri-800">Add employee</a>
                @endcan
            </div>
        </div>

        <form method="GET" action="{{ route('employees.index') }}" class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
            <div class="xl:col-span-2">
                <label for="search" class="sr-only">Search by employee ID or name</label>
                <input id="search" name="search" type="search" value="{{ request('search') }}" maxlength="100" placeholder="Search ID or name"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-hazri-600 focus:outline-none focus:ring-2 focus:ring-hazri-100">
            </div>
            <div>
                <label for="branch-filter" class="sr-only">Branch</label>
                <select id="branch-filter" name="branch_id" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm focus:border-hazri-600 focus:outline-none focus:ring-2 focus:ring-hazri-100">
                    <option value="">All assigned branches</option>
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->id }}" @selected(request('branch_id') == $branch->id)>{{ $branch->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="department-filter" class="sr-only">Department</label>
                <select id="department-filter" name="department_id" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm focus:border-hazri-600 focus:outline-none focus:ring-2 focus:ring-hazri-100">
                    <option value="">All departments</option>
                    @foreach ($departments as $department)
                        <option value="{{ $department->id }}" @selected(request('department_id') == $department->id)>{{ $department->name }} · {{ $department->branch->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex gap-2">
                <select name="status" aria-label="Employment status" class="min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm focus:border-hazri-600 focus:outline-none focus:ring-2 focus:ring-hazri-100">
                    <option value="">All statuses</option>
                    <option value="active" @selected(request('status') === 'active')>Active</option>
                    <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
                </select>
                <button type="submit" class="rounded-lg border border-slate-300 px-3 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50">Filter</button>
            </div>
            <label class="inline-flex items-center gap-2 text-sm text-slate-700 sm:col-span-2">
                <input type="checkbox" name="include_archived" value="1" @checked(request()->boolean('include_archived'))
                    class="size-4 rounded border-slate-300 text-hazri-700 focus:ring-hazri-600">
                Include archived records
            </label>
        </form>

        <div class="mt-5 overflow-x-auto">
            <table class="w-full min-w-[760px] text-left text-sm">
                <thead class="border-b border-slate-200 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th scope="col" class="px-3 py-3 font-medium">Employee</th>
                        <th scope="col" class="px-3 py-3 font-medium">Branch / department</th>
                        <th scope="col" class="px-3 py-3 font-medium">Designation</th>
                        <th scope="col" class="px-3 py-3 font-medium">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($employees as $employee)
                        <tr>
                            <td class="px-3 py-4">
                                <a href="{{ route('employees.show', $employee) }}" class="font-semibold text-hazri-800 hover:text-ink">{{ $employee->full_name }}</a>
                                <p class="mt-1 text-xs text-slate-500">{{ $employee->employee_code }}</p>
                            </td>
                            <td class="px-3 py-4">
                                <p class="text-slate-800">{{ $employee->branch->name }}</p>
                                <p class="mt-1 text-xs text-slate-500">{{ $employee->department?->name ?? 'No department' }}</p>
                            </td>
                            <td class="px-3 py-4">{{ $employee->designation->name }}</td>
                            <td class="px-3 py-4">
                                <div class="flex flex-wrap gap-1.5">
                                    <span class="rounded-full px-2.5 py-1 text-xs font-medium {{ $employee->status === 'active' ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">{{ ucfirst($employee->status) }}</span>
                                    @if ($employee->archived_at)
                                        <span class="rounded-full bg-amber-50 px-2.5 py-1 text-xs font-medium text-amber-800">Archived</span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-3 py-12 text-center text-slate-500">No employees found for this view.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-5">{{ $employees->links() }}</div>
    </section>
@endsection
