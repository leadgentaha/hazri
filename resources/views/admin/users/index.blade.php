@extends('layouts.app')

@section('title', 'User management')
@section('heading', 'User management')

@section('content')
    @php
        $me = auth()->user();
        $canCreate = $me->can('users.manage') && $me->can('roles.manage');
        $canRoles = $me->can('roles.manage');
        $canStatus = $me->can('users.manage');
        $activeFilters = collect($filters)->filter(fn ($v) => $v !== null && $v !== '');
    @endphp

    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="text-sm text-ink-soft">Manage sign-in accounts, roles, and branch access scopes.</p>
            </div>
            @if ($canCreate)
                <a href="{{ route('admin.users.create') }}" class="btn btn-primary">
                    <svg aria-hidden="true" class="size-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2"><path d="M8 3v10M3 8h10"/></svg>
                    Create user
                </a>
            @endif
        </div>

        @if (session('status'))
            <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $errors->first() }}</div>
        @endif

        {{-- Summary stats --}}
        <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div class="relative rounded-xl border border-rule bg-white px-4 py-3 hover:border-slate-300">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft"><a href="{{ route('admin.users.index') }}" class="after:absolute after:inset-0 focus-visible:outline-none">Total accounts</a></dt>
                <dd class="mt-1 text-2xl font-bold tabular">{{ number_format($counts['total']) }}</dd>
            </div>
            <div class="relative rounded-xl border border-rule bg-white px-4 py-3 hover:border-slate-300">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft"><a href="{{ route('admin.users.index', ['status' => 'active']) }}" class="after:absolute after:inset-0 focus-visible:outline-none">Active</a></dt>
                <dd class="mt-1 text-2xl font-bold tabular">{{ number_format($counts['active']) }}</dd>
            </div>
            <div class="relative rounded-xl border border-rule bg-white px-4 py-3 hover:border-slate-300">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft"><a href="{{ route('admin.users.index', ['status' => 'inactive']) }}" class="after:absolute after:inset-0 focus-visible:outline-none">Inactive</a></dt>
                <dd class="mt-1 text-2xl font-bold tabular">{{ number_format($counts['inactive']) }}</dd>
            </div>
            <div class="relative rounded-xl border border-rule bg-white px-4 py-3 hover:border-slate-300">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft"><a href="{{ route('admin.users.index', ['role' => 'super-admin']) }}" class="after:absolute after:inset-0 focus-visible:outline-none">Super admins</a></dt>
                <dd class="mt-1 text-2xl font-bold tabular">{{ number_format($counts['super_admins']) }}</dd>
            </div>
        </dl>

        {{-- Auto-submit filter bar --}}
        <form method="GET" action="{{ route('admin.users.index') }}" data-auto-submit class="flex flex-wrap items-end gap-3 rounded-xl border border-rule bg-white p-3">
            <div class="min-w-52 flex-1">
                <label for="user-search" class="sr-only">Search users</label>
                <input id="user-search" name="search" type="search" value="{{ $filters['search'] }}" maxlength="100" placeholder="Search by name or email" class="w-full text-sm">
            </div>
            <div>
                <label for="user-role" class="sr-only">Role</label>
                <select id="user-role" name="role" class="text-sm">
                    <option value="">All roles</option>
                    @foreach ($roles as $role)<option value="{{ $role->name }}" @selected($filters['role'] === $role->name)>{{ str($role->name)->replace('-', ' ')->title()->replace('Hr ', 'HR ') }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="user-branch" class="sr-only">Branch</label>
                <select id="user-branch" name="branch_id" class="text-sm">
                    <option value="">All branches</option>
                    @foreach ($branches as $branch)<option value="{{ $branch->id }}" @selected($filters['branch_id'] === $branch->id)>{{ $branch->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="user-status" class="sr-only">Status</label>
                <select id="user-status" name="status" class="text-sm">
                    <option value="">All statuses</option>
                    <option value="active" @selected($filters['status'] === 'active')>Active</option>
                    <option value="inactive" @selected($filters['status'] === 'inactive')>Inactive</option>
                </select>
            </div>
            @if ($activeFilters->isNotEmpty())
                <a href="{{ route('admin.users.index') }}" class="btn btn-quiet text-xs">Clear</a>
            @endif
            <noscript><button class="btn btn-quiet">Search</button></noscript>
        </form>

        <section class="overflow-hidden rounded-xl border border-rule bg-white">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-rule bg-slate-50 text-xs font-semibold uppercase tracking-wide text-ink-soft max-md:hidden">
                        <tr>
                            <th class="px-4 py-2.5">User</th>
                            <th class="px-4 py-2.5">Roles</th>
                            <th class="px-4 py-2.5">Branch access</th>
                            <th class="px-4 py-2.5">Status</th>
                            <th class="px-4 py-2.5 text-right"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-rule">
                        @forelse ($users as $managedUser)
                            <tr class="hover:bg-hazri-50/40 max-md:grid max-md:grid-cols-[1fr_auto] max-md:gap-2 max-md:px-4 max-md:py-3">
                                <td class="px-4 py-3 max-md:p-0">
                                    <p class="font-semibold text-ink">{{ $managedUser->name }}</p>
                                    <p class="text-xs text-ink-soft">{{ $managedUser->email }}</p>
                                </td>
                                <td class="px-4 py-3 max-md:col-span-2 max-md:p-0">
                                    <div class="flex flex-wrap gap-1">
                                        @forelse ($managedUser->roles as $role)
                                            <span class="rounded-md border border-rule bg-slate-50 px-2 py-0.5 text-xs font-medium text-ink">{{ str($role->name)->replace('-', ' ')->title()->replace('Hr ', 'HR ') }}</span>
                                        @empty
                                            <span class="text-xs text-ink-soft">No roles</span>
                                        @endforelse
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-xs text-ink-soft max-md:col-span-2 max-md:p-0">
                                    @if ($managedUser->hasAnyRole(['super-admin', 'hr-admin']))
                                        <span class="font-medium text-ink">All branches</span>
                                    @elseif ($managedUser->branches->isNotEmpty())
                                        {{ $managedUser->branches->pluck('name')->join(', ') }}
                                    @else
                                        <span>None assigned</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 max-md:col-start-2 max-md:row-start-1 max-md:p-0 max-md:text-right">
                                    <x-stamp :status="$managedUser->is_active ? 'active' : 'neutral'">{{ $managedUser->is_active ? 'Active' : 'Inactive' }}</x-stamp>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-right max-md:col-span-2 max-md:p-0 max-md:text-left">
                                    @if ($managedUser->is($me))
                                        <span class="text-xs text-ink-soft">Current account</span>
                                    @else
                                        <div class="inline-flex items-center gap-1.5">
                                            @if ($canRoles)
                                                <button type="button" class="btn btn-quiet px-2.5 py-1 text-xs"
                                                    data-user-access
                                                    data-action="{{ route('admin.users.roles.update', $managedUser) }}"
                                                    data-name="{{ $managedUser->name }}"
                                                    data-email="{{ $managedUser->email }}"
                                                    data-roles='@json($managedUser->roles->pluck("id")->values())'
                                                    data-branches='@json($managedUser->branches->pluck("id")->values())'>
                                                    Edit access
                                                </button>
                                            @endif
                                            @if ($canStatus)
                                                <form method="POST" action="{{ route('admin.users.status.update', $managedUser) }}"
                                                    data-confirm="{{ $managedUser->is_active ? 'Deactivate' : 'Activate' }} {{ $managedUser->name }}?">
                                                    @csrf @method('PATCH')
                                                    <input type="hidden" name="is_active" value="{{ $managedUser->is_active ? '0' : '1' }}">
                                                    <button class="btn btn-quiet px-2.5 py-1 text-xs {{ $managedUser->is_active ? 'text-red-700 hover:bg-red-50' : '' }}">
                                                        {{ $managedUser->is_active ? 'Deactivate' : 'Activate' }}
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-5 py-8 text-center text-ink-soft">No user accounts match these filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($users->hasPages())<div class="border-t border-rule px-5 py-3">{{ $users->links() }}</div>@endif
        </section>
    </div>

    {{-- Edit access drawer --}}
    @if ($canRoles)
        <dialog id="user-access-drawer" data-dialog aria-labelledby="ua-title" class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-md border-l border-rule bg-white p-0 text-ink shadow-2xl">
            <form method="POST" action="#" class="flex h-full flex-col" data-ua-form>
                @csrf @method('PATCH')
                <header class="flex items-center justify-between border-b border-rule px-5 py-4">
                    <div>
                        <h2 id="ua-title" class="text-base font-semibold">Edit user access</h2>
                        <p class="text-xs text-ink-soft" data-ua-subtitle></p>
                    </div>
                    <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">
                        <svg aria-hidden="true" class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg>
                    </button>
                </header>
                <div class="flex-1 space-y-5 overflow-y-auto px-5 py-5">
                    <fieldset>
                        <legend class="text-sm font-semibold">Roles</legend>
                        <div class="mt-2 space-y-2">
                            @foreach ($roles as $role)
                                <label class="flex cursor-pointer items-center gap-2.5 rounded-lg border border-rule px-3 py-2 text-sm hover:bg-slate-50 has-[:checked]:border-hazri-600 has-[:checked]:bg-hazri-50">
                                    <input type="checkbox" name="role_ids[]" value="{{ $role->id }}" data-ua-role>
                                    <span class="font-medium">{{ str($role->name)->replace('-', ' ')->title()->replace('Hr ', 'HR ') }}</span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    <fieldset>
                        <legend class="text-sm font-semibold">Branch access</legend>
                        <p class="mt-0.5 text-xs text-ink-soft">Required for roles viewing employees, except Super Admin and HR Admin.</p>
                        <div class="mt-2 space-y-2">
                            @foreach ($branches as $branch)
                                <label class="flex cursor-pointer items-center gap-2.5 rounded-lg border border-rule px-3 py-2 text-sm hover:bg-slate-50 has-[:checked]:border-hazri-600 has-[:checked]:bg-hazri-50">
                                    <input type="checkbox" name="branch_ids[]" value="{{ $branch->id }}" data-ua-branch>
                                    <span>{{ $branch->name }} <span class="text-xs text-ink-soft">({{ $branch->code }})</span></span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                </div>
                <footer class="flex justify-end gap-2 border-t border-rule px-5 py-4">
                    <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                    <button class="btn btn-primary">Save access</button>
                </footer>
            </form>
        </dialog>
    @endif
@endsection

@push('scripts')
    <script>
        const uaDialog = document.getElementById('user-access-drawer');
        if (uaDialog) {
            const form = uaDialog.querySelector('[data-ua-form]');
            const sub = uaDialog.querySelector('[data-ua-subtitle]');
            const roleBoxes = [...uaDialog.querySelectorAll('[data-ua-role]')];
            const branchBoxes = [...uaDialog.querySelectorAll('[data-ua-branch]')];
            document.querySelectorAll('[data-user-access]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    form.action = btn.dataset.action || '#';
                    if (sub) sub.textContent = `${btn.dataset.name} · ${btn.dataset.email}`;
                    const rIds = new Set(JSON.parse(btn.dataset.roles || '[]').map(Number));
                    const bIds = new Set(JSON.parse(btn.dataset.branches || '[]').map(Number));
                    roleBoxes.forEach((b) => { b.checked = rIds.has(Number(b.value)); });
                    branchBoxes.forEach((b) => { b.checked = bIds.has(Number(b.value)); });
                    uaDialog.showModal();
                });
            });
        }
    </script>
@endpush
