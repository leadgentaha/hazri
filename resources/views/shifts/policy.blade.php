@extends('layouts.app')

@section('title', 'Attendance policy')
@section('heading', 'Shifts & schedules')

@section('content')
    @php
        $createFailed = $errors->any() && old('_drawer') === 'create-status-option';
    @endphp

    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            @include('shifts.partials.tabs', ['current' => 'policy'])
            @if ($canManagePolicy)
                <button type="button" data-dialog-open="create-status-option" class="btn btn-primary">
                    <svg aria-hidden="true" class="size-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2"><path d="M8 3v10M3 8h10"/></svg>
                    Add status option
                </button>
            @endif
        </div>

        <p class="rounded-xl border border-rule bg-white px-4 py-3 text-sm text-ink-soft">
            Configure the attendance status categories approved for each branch. No categories are preselected and no automatic late or absence deductions are performed here.
        </p>

        @if ($statusOptions->isEmpty())
            <div class="rounded-xl border border-rule bg-white px-6 py-12 text-center">
                <p class="font-semibold">No attendance status categories are configured.</p>
                <p class="mx-auto mt-1 max-w-md text-sm text-ink-soft">Authorized staff cannot record attendance until categories are configured for their branch.</p>
                @if ($canManagePolicy)
                    <button type="button" data-dialog-open="create-status-option" class="btn btn-primary mt-4">Add the first status option</button>
                @endif
            </div>
        @else
            <div class="overflow-hidden rounded-xl border border-rule bg-white">
                <table class="w-full text-sm">
                    <thead class="border-b border-rule bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-ink-soft max-md:hidden">
                        <tr>
                            <th scope="col" class="px-4 py-2.5">Display label</th>
                            <th scope="col" class="px-4 py-2.5">Code</th>
                            <th scope="col" class="px-4 py-2.5">Branch</th>
                            <th scope="col" class="px-4 py-2.5">Status</th>
                            @if ($canManagePolicy)
                                <th scope="col" class="px-4 py-2.5 text-right"><span class="sr-only">Actions</span></th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-rule">
                        @foreach ($statusOptions as $option)
                            <tr class="hover:bg-hazri-50/40 max-md:grid max-md:grid-cols-[1fr_auto] max-md:gap-x-3 max-md:gap-y-1 max-md:px-4 max-md:py-3">
                                <td class="px-4 py-3 font-medium text-ink max-md:p-0">{{ $option->label }}</td>
                                <td class="px-4 py-3 tabular text-ink-soft max-md:col-start-1 max-md:p-0">{{ $option->code }}</td>
                                <td class="px-4 py-3 text-ink-soft max-md:col-span-2 max-md:p-0">{{ $option->branch->name }}</td>
                                <td class="px-4 py-3 max-md:col-start-2 max-md:row-start-1 max-md:p-0 max-md:text-right">
                                    <x-stamp :status="$option->is_active ? 'active' : 'inactive'" />
                                </td>
                                @if ($canManagePolicy)
                                    <td class="px-4 py-3 text-right max-md:col-start-2 max-md:p-0">
                                        <form method="POST" action="{{ route('attendance.status-options.update', $option) }}"
                                            data-confirm="{{ $option->is_active ? 'Deactivate this status option? Historical attendance records will keep it, but it will no longer appear for new entries.' : 'Reactivate this status option for new attendance entries?' }}"
                                            data-confirm-title="{{ $option->is_active ? 'Deactivate status option' : 'Reactivate status option' }}"
                                            data-confirm-button="{{ $option->is_active ? 'Deactivate' : 'Reactivate' }}">
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="return_to" value="policy">
                                            <input type="hidden" name="is_active" value="{{ $option->is_active ? 0 : 1 }}">
                                            <button class="btn btn-quiet px-2.5 py-1.5 text-xs">{{ $option->is_active ? 'Deactivate' : 'Reactivate' }}</button>
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $statusOptions->links() }}
        @endif
    </div>

    @if ($canManagePolicy)
        <dialog id="create-status-option" data-dialog @if ($createFailed) data-open-on-load @endif aria-labelledby="create-status-title"
            class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-md border-l border-rule bg-white p-0 text-ink shadow-2xl">
            <form method="POST" action="{{ route('attendance.status-options.store') }}" class="flex h-full flex-col">
                @csrf
                <input type="hidden" name="_drawer" value="create-status-option">
                <input type="hidden" name="return_to" value="policy">
                <header class="flex items-center justify-between border-b border-rule px-5 py-4">
                    <div>
                        <h2 id="create-status-title" class="text-base font-semibold">Add attendance status option</h2>
                        <p class="text-xs text-ink-soft">Branch-specific category for attendance registers.</p>
                    </div>
                    <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">
                        <svg aria-hidden="true" class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg>
                    </button>
                </header>
                <div class="flex-1 space-y-4 overflow-y-auto px-5 py-4">
                    <div>
                        <label for="status-branch" class="block text-sm font-medium text-ink">Branch</label>
                        <select id="status-branch" name="branch_id" required class="mt-1 block w-full">
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}" @selected((int) old('branch_id') === $branch->id)>{{ $branch->name }}</option>
                            @endforeach
                        </select>
                        @if ($createFailed)<x-field-error name="branch_id" />@endif
                    </div>
                    <div>
                        <label for="status-code" class="block text-sm font-medium text-ink">Option code</label>
                        <input id="status-code" name="code" maxlength="32" required value="{{ $createFailed ? old('code') : '' }}" placeholder="e.g. PRESENT" class="mt-1 block w-full uppercase">
                        @if ($createFailed)<x-field-error name="code" />@endif
                    </div>
                    <div>
                        <label for="status-label" class="block text-sm font-medium text-ink">Display label</label>
                        <input id="status-label" name="label" maxlength="64" required value="{{ $createFailed ? old('label') : '' }}" placeholder="e.g. Present" class="mt-1 block w-full">
                        @if ($createFailed)<x-field-error name="label" />@endif
                    </div>
                </div>
                <footer class="flex justify-end gap-2 border-t border-rule px-5 py-4">
                    <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                    <button class="btn btn-primary">Add status option</button>
                </footer>
            </form>
        </dialog>
    @endif
@endsection
