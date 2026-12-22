@extends('layouts.app')

@section('title', 'Organization')
@section('heading', 'Organization')

@section('content')
    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <nav aria-label="Organization sections" class="flex gap-1 border-b border-rule">
                @foreach ([
                    'all' => ['Overview', $counts['branches'] + $counts['departments'] + $counts['designations']],
                    'branches' => ['Branches', $counts['branches']],
                    'departments' => ['Departments', $counts['departments']],
                    'designations' => ['Designations', $counts['designations']],
                ] as $key => [$label, $count])
                    <a href="{{ route('organization.index', $key === 'all' ? [] : ['tab' => $key]) }}" @if ($tab === $key) aria-current="page" @endif
                        class="-mb-px inline-flex items-center gap-2 border-b-2 px-3 pb-2.5 pt-1 text-sm font-semibold {{ $tab === $key ? 'border-hazri-700 text-ink' : 'border-transparent text-ink-soft hover:text-ink' }}">
                        {{ $label }}
                        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs tabular text-ink-soft">{{ $count }}</span>
                    </a>
                @endforeach
            </nav>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('organization.print') }}" target="_blank" rel="noopener" class="btn btn-quiet">Print A4</a>
                @if ($tab === 'all' || $tab === 'branches')
                    <button type="button" data-dialog-open="new-branch-drawer" class="btn {{ $tab === 'branches' ? 'btn-primary' : 'btn-quiet' }}">Add branch</button>
                @endif
                @if ($tab === 'all' || $tab === 'departments')
                    <button type="button" data-dialog-open="new-department-drawer" class="btn {{ $tab === 'departments' ? 'btn-primary' : 'btn-quiet' }}">Add department</button>
                @endif
                @if ($tab === 'all' || $tab === 'designations')
                    <button type="button" data-dialog-open="new-designation-drawer" class="btn {{ $tab === 'designations' ? 'btn-primary' : 'btn-quiet' }}">Add designation</button>
                @endif
            </div>
        </div>

        @if (session('status'))
            <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $errors->first() }}</div>
        @endif

        {{-- Filter bar --}}
        <form method="GET" action="{{ route('organization.index') }}" data-auto-submit class="flex flex-wrap items-end gap-3 rounded-xl border border-rule bg-white p-3">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div class="min-w-52 flex-1">
                <label for="org-search" class="sr-only">Search</label>
                <input id="org-search" type="search" name="search" value="{{ $search }}" placeholder="Search {{ $tab }}…" maxlength="100" class="w-full text-sm">
            </div>
            @if ($tab === 'departments')
                <div>
                    <label for="org-branch" class="sr-only">Branch</label>
                    <select id="org-branch" name="branch_id" class="text-sm">
                        <option value="">All branches</option>
                        @foreach ($activeBranches as $b)<option value="{{ $b->id }}" @selected($branchId === $b->id)>{{ $b->name }}</option>@endforeach
                    </select>
                </div>
            @endif
            <div>
                <label for="org-state" class="sr-only">Status</label>
                <select id="org-state" name="state" class="text-sm">
                    <option value="">All statuses</option>
                    <option value="active" @selected($state === 'active')>Active only</option>
                    <option value="inactive" @selected($state === 'inactive')>Inactive only</option>
                </select>
            </div>
            @if ($search !== '' || $state || $branchId)
                <a href="{{ route('organization.index', ['tab' => $tab]) }}" class="btn btn-quiet text-xs">Clear</a>
            @endif
            <noscript><button class="btn btn-quiet">Filter</button></noscript>
        </form>

        @if ($tab === 'all' || $tab === 'branches')
            <section class="overflow-hidden rounded-xl border border-rule bg-white">
                <header class="border-b border-rule px-5 py-3.5"><h2 class="font-semibold">Branches</h2></header>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-rule bg-slate-50 text-xs font-semibold uppercase tracking-wide text-ink-soft">
                            <tr>
                                <th class="px-4 py-2.5">Code</th>
                                <th class="px-4 py-2.5">Branch</th>
                                <th class="px-4 py-2.5">Contact</th>
                                <th class="px-4 py-2.5 text-right">Departments</th>
                                <th class="px-4 py-2.5 text-right">Employees</th>
                                <th class="px-4 py-2.5">Status</th>
                                <th class="px-4 py-2.5 text-right"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-rule">
                            @forelse ($branches as $branch)
                                <tr class="hover:bg-hazri-50/40">
                                    <td class="px-4 py-3 font-mono text-xs font-semibold">{{ $branch->code }}</td>
                                    <td class="px-4 py-3 font-semibold text-ink">{{ $branch->name }}</td>
                                    <td class="px-4 py-3 text-xs text-ink-soft">
                                        {{ $branch->phone ?: '—' }}
                                        @if ($branch->address)<span class="block max-w-xs truncate">{{ $branch->address }}</span>@endif
                                    </td>
                                    <td class="px-4 py-3 text-right tabular">{{ $branch->departments_count }}</td>
                                    <td class="px-4 py-3 text-right tabular">{{ $branch->employees_count }}</td>
                                    <td class="px-4 py-3"><x-stamp :status="$branch->is_active ? 'active' : 'neutral'">{{ $branch->is_active ? 'Active' : 'Inactive' }}</x-stamp></td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right">
                                        <div class="inline-flex items-center gap-1.5">
                                            <button type="button" class="btn btn-quiet px-2.5 py-1 text-xs"
                                                data-org-edit="branch"
                                                data-action="{{ route('organization.branches.update', $branch) }}"
                                                data-code="{{ $branch->code }}"
                                                data-name="{{ $branch->name }}"
                                                data-phone="{{ $branch->phone ?? '' }}"
                                                data-address="{{ $branch->address ?? '' }}">Edit</button>
                                            <form method="POST" action="{{ route('organization.branches.status', $branch) }}"
                                                data-confirm="{{ $branch->is_active ? 'Deactivate' : 'Activate' }} branch {{ $branch->name }}? Existing employee history will be retained.">
                                                @csrf @method('PATCH')
                                                <input type="hidden" name="is_active" value="{{ $branch->is_active ? 0 : 1 }}">
                                                <button class="btn btn-quiet px-2.5 py-1 text-xs">{{ $branch->is_active ? 'Deactivate' : 'Activate' }}</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="px-5 py-8 text-center text-ink-soft">No branches match your filters.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($branches->hasPages())<div class="border-t border-rule px-5 py-3">{{ $branches->links() }}</div>@endif
            </section>
        @endif
        @if ($tab === 'all' || $tab === 'departments')
            <section class="overflow-hidden rounded-xl border border-rule bg-white">
                <header class="border-b border-rule px-5 py-3.5"><h2 class="font-semibold">Departments</h2></header>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-rule bg-slate-50 text-xs font-semibold uppercase tracking-wide text-ink-soft">
                            <tr>
                                <th class="px-4 py-2.5">Department</th>
                                <th class="px-4 py-2.5">Branch</th>
                                <th class="px-4 py-2.5 text-right">Employees</th>
                                <th class="px-4 py-2.5">Status</th>
                                <th class="px-4 py-2.5 text-right"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-rule">
                            @forelse ($departments as $department)
                                <tr class="hover:bg-hazri-50/40">
                                    <td class="px-4 py-3 font-semibold text-ink">{{ $department->name }}</td>
                                    <td class="px-4 py-3 text-ink-soft">{{ $department->branch?->name }}</td>
                                    <td class="px-4 py-3 text-right tabular">{{ $department->employees_count }}</td>
                                    <td class="px-4 py-3"><x-stamp :status="$department->is_active ? 'active' : 'neutral'">{{ $department->is_active ? 'Active' : 'Inactive' }}</x-stamp></td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right">
                                        <div class="inline-flex items-center gap-1.5">
                                            <button type="button" class="btn btn-quiet px-2.5 py-1 text-xs"
                                                data-org-edit="department"
                                                data-action="{{ route('organization.departments.update', $department) }}"
                                                data-name="{{ $department->name }}"
                                                data-branch="{{ $department->branch?->name }}">Edit</button>
                                            <form method="POST" action="{{ route('organization.departments.status', $department) }}"
                                                data-confirm="{{ $department->is_active ? 'Deactivate' : 'Activate' }} department {{ $department->name }}?">
                                                @csrf @method('PATCH')
                                                <input type="hidden" name="is_active" value="{{ $department->is_active ? 0 : 1 }}">
                                                <button class="btn btn-quiet px-2.5 py-1 text-xs">{{ $department->is_active ? 'Deactivate department' : 'Activate department' }}</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-5 py-8 text-center text-ink-soft">No departments match your filters.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($departments->hasPages())<div class="border-t border-rule px-5 py-3">{{ $departments->links() }}</div>@endif
            </section>
        @endif
        @if ($tab === 'all' || $tab === 'designations')
            <section class="overflow-hidden rounded-xl border border-rule bg-white">
                <header class="border-b border-rule px-5 py-3.5"><h2 class="font-semibold">Designations</h2></header>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-rule bg-slate-50 text-xs font-semibold uppercase tracking-wide text-ink-soft">
                            <tr>
                                <th class="px-4 py-2.5">Designation</th>
                                <th class="px-4 py-2.5 text-right">Employees</th>
                                <th class="px-4 py-2.5">Status</th>
                                <th class="px-4 py-2.5 text-right"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-rule">
                            @forelse ($designations as $designation)
                                <tr class="hover:bg-hazri-50/40">
                                    <td class="px-4 py-3 font-semibold text-ink">{{ $designation->name }}</td>
                                    <td class="px-4 py-3 text-right tabular">{{ $designation->employees_count }}</td>
                                    <td class="px-4 py-3"><x-stamp :status="$designation->is_active ? 'active' : 'neutral'">{{ $designation->is_active ? 'Active' : 'Inactive' }}</x-stamp></td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right">
                                        <div class="inline-flex items-center gap-1.5">
                                            <button type="button" class="btn btn-quiet px-2.5 py-1 text-xs"
                                                data-org-edit="designation"
                                                data-action="{{ route('organization.designations.update', $designation) }}"
                                                data-name="{{ $designation->name }}">Edit</button>
                                            <form method="POST" action="{{ route('organization.designations.status', $designation) }}"
                                                data-confirm="{{ $designation->is_active ? 'Deactivate' : 'Activate' }} designation {{ $designation->name }}?">
                                                @csrf @method('PATCH')
                                                <input type="hidden" name="is_active" value="{{ $designation->is_active ? 0 : 1 }}">
                                                <button class="btn btn-quiet px-2.5 py-1 text-xs">{{ $designation->is_active ? 'Deactivate designation' : 'Activate designation' }}</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="px-5 py-8 text-center text-ink-soft">No designations match your filters.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($designations->hasPages())<div class="border-t border-rule px-5 py-3">{{ $designations->links() }}</div>@endif
            </section>
        @endif
    </div>

    {{-- Create drawers --}}
    <dialog id="new-branch-drawer" data-dialog aria-labelledby="new-branch-title" class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-md border-l border-rule bg-white p-0 text-ink shadow-2xl">
        <form method="POST" action="{{ route('organization.branches.store') }}" class="flex h-full flex-col">
            @csrf
            <header class="flex items-center justify-between border-b border-rule px-5 py-4">
                <h2 id="new-branch-title" class="text-base font-semibold">Add branch</h2>
                <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close"><svg class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg></button>
            </header>
            <div class="flex-1 space-y-4 overflow-y-auto px-5 py-5">
                <div><label for="nb-code" class="text-sm font-medium">Branch code</label><input id="nb-code" name="code" value="{{ old('code') }}" required maxlength="32" class="mt-1 w-full text-sm"></div>
                <div><label for="nb-name" class="text-sm font-medium">Branch name</label><input id="nb-name" name="name" value="{{ old('name') }}" required maxlength="255" class="mt-1 w-full text-sm"></div>
                <div><label for="nb-phone" class="text-sm font-medium">Phone <span class="font-normal text-ink-soft">(optional)</span></label><input id="nb-phone" name="phone" value="{{ old('phone') }}" maxlength="32" class="mt-1 w-full text-sm"></div>
                <div><label for="nb-addr" class="text-sm font-medium">Address <span class="font-normal text-ink-soft">(optional)</span></label><textarea id="nb-addr" name="address" rows="2" maxlength="5000" class="mt-1 w-full text-sm">{{ old('address') }}</textarea></div>
            </div>
            <footer class="flex justify-end gap-2 border-t border-rule px-5 py-4">
                <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                <button class="btn btn-primary">Add branch</button>
            </footer>
        </form>
    </dialog>

    <dialog id="new-department-drawer" data-dialog aria-labelledby="new-dept-title" class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-md border-l border-rule bg-white p-0 text-ink shadow-2xl">
        <form method="POST" action="{{ route('organization.departments.store') }}" class="flex h-full flex-col">
            @csrf
            <header class="flex items-center justify-between border-b border-rule px-5 py-4">
                <h2 id="new-dept-title" class="text-base font-semibold">Add department</h2>
                <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close"><svg class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg></button>
            </header>
            <div class="flex-1 space-y-4 overflow-y-auto px-5 py-5">
                <div>
                    <label for="nd-branch" class="text-sm font-medium">Branch</label>
                    <select id="nd-branch" name="branch_id" required class="mt-1 w-full text-sm">
                        <option value="">Select a branch</option>
                        @foreach ($activeBranches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }} ({{ $branch->code }})</option>@endforeach
                    </select>
                </div>
                <div><label for="nd-name" class="text-sm font-medium">Department name</label><input id="nd-name" name="name" required maxlength="255" class="mt-1 w-full text-sm"></div>
            </div>
            <footer class="flex justify-end gap-2 border-t border-rule px-5 py-4">
                <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                <button class="btn btn-primary">Add department</button>
            </footer>
        </form>
    </dialog>

    <dialog id="new-designation-drawer" data-dialog aria-labelledby="new-desig-title" class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-md border-l border-rule bg-white p-0 text-ink shadow-2xl">
        <form method="POST" action="{{ route('organization.designations.store') }}" class="flex h-full flex-col">
            @csrf
            <header class="flex items-center justify-between border-b border-rule px-5 py-4">
                <h2 id="new-desig-title" class="text-base font-semibold">Add designation</h2>
                <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close"><svg class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg></button>
            </header>
            <div class="flex-1 space-y-4 overflow-y-auto px-5 py-5">
                <div><label for="ndes-name" class="text-sm font-medium">Designation name</label><input id="ndes-name" name="name" required maxlength="255" class="mt-1 w-full text-sm"></div>
            </div>
            <footer class="flex justify-end gap-2 border-t border-rule px-5 py-4">
                <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                <button class="btn btn-primary">Add designation</button>
            </footer>
        </form>
    </dialog>

    {{-- Shared edit drawers --}}
    <dialog id="edit-branch-drawer" data-dialog aria-labelledby="eb-title" class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-md border-l border-rule bg-white p-0 text-ink shadow-2xl">
        <form method="POST" action="#" class="flex h-full flex-col">
            @csrf @method('PATCH')
            <header class="flex items-center justify-between border-b border-rule px-5 py-4">
                <h2 id="eb-title" class="text-base font-semibold">Edit branch</h2>
                <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close"><svg class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg></button>
            </header>
            <div class="flex-1 space-y-4 overflow-y-auto px-5 py-5">
                <div><label for="eb-code" class="text-sm font-medium">Code</label><input id="eb-code" name="code" required maxlength="32" class="mt-1 w-full text-sm"></div>
                <div><label for="eb-name" class="text-sm font-medium">Name</label><input id="eb-name" name="name" required maxlength="255" class="mt-1 w-full text-sm"></div>
                <div><label for="eb-phone" class="text-sm font-medium">Phone</label><input id="eb-phone" name="phone" maxlength="32" class="mt-1 w-full text-sm"></div>
                <div><label for="eb-addr" class="text-sm font-medium">Address</label><textarea id="eb-addr" name="address" rows="2" maxlength="5000" class="mt-1 w-full text-sm"></textarea></div>
            </div>
            <footer class="flex justify-end gap-2 border-t border-rule px-5 py-4">
                <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                <button class="btn btn-primary">Save branch</button>
            </footer>
        </form>
    </dialog>

    <dialog id="edit-department-drawer" data-dialog aria-labelledby="ed-title" class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-md border-l border-rule bg-white p-0 text-ink shadow-2xl">
        <form method="POST" action="#" class="flex h-full flex-col">
            @csrf @method('PATCH')
            <header class="flex items-center justify-between border-b border-rule px-5 py-4">
                <div>
                    <h2 id="ed-title" class="text-base font-semibold">Edit department</h2>
                    <p class="text-xs text-ink-soft" data-ed-branch></p>
                </div>
                <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close"><svg class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg></button>
            </header>
            <div class="flex-1 space-y-4 overflow-y-auto px-5 py-5">
                <div><label for="ed-name" class="text-sm font-medium">Department name</label><input id="ed-name" name="name" required maxlength="255" class="mt-1 w-full text-sm"></div>
            </div>
            <footer class="flex justify-end gap-2 border-t border-rule px-5 py-4">
                <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                <button class="btn btn-primary">Save department</button>
            </footer>
        </form>
    </dialog>

    <dialog id="edit-designation-drawer" data-dialog aria-labelledby="edes-title" class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-md border-l border-rule bg-white p-0 text-ink shadow-2xl">
        <form method="POST" action="#" class="flex h-full flex-col">
            @csrf @method('PATCH')
            <header class="flex items-center justify-between border-b border-rule px-5 py-4">
                <h2 id="edes-title" class="text-base font-semibold">Edit designation</h2>
                <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close"><svg class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg></button>
            </header>
            <div class="flex-1 space-y-4 overflow-y-auto px-5 py-5">
                <div><label for="edes-name" class="text-sm font-medium">Designation name</label><input id="edes-name" name="name" required maxlength="255" class="mt-1 w-full text-sm"></div>
            </div>
            <footer class="flex justify-end gap-2 border-t border-rule px-5 py-4">
                <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                <button class="btn btn-primary">Save designation</button>
            </footer>
        </form>
    </dialog>
@endsection

@push('scripts')
    <script>
        document.querySelectorAll('[data-org-edit]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const kind = btn.dataset.orgEdit;
                const dialog = document.getElementById(`edit-${kind}-drawer`);
                if (!dialog) return;
                const form = dialog.querySelector('form');
                form.action = btn.dataset.action || '#';
                if (kind === 'branch') {
                    form.querySelector('[name="code"]').value = btn.dataset.code || '';
                    form.querySelector('[name="name"]').value = btn.dataset.name || '';
                    form.querySelector('[name="phone"]').value = btn.dataset.phone || '';
                    form.querySelector('[name="address"]').value = btn.dataset.address || '';
                } else if (kind === 'department') {
                    form.querySelector('[name="name"]').value = btn.dataset.name || '';
                    const b = dialog.querySelector('[data-ed-branch]');
                    if (b) b.textContent = btn.dataset.branch || '';
                } else if (kind === 'designation') {
                    form.querySelector('[name="name"]').value = btn.dataset.name || '';
                }
                dialog.showModal();
            });
        });
    </script>
@endpush
