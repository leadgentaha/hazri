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
        $rolePermsMap = $roles->mapWithKeys(fn ($r) => [$r->id => $r->permissions->pluck('id')->all()])->all();
    @endphp

    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <p class="text-sm text-ink-soft">Manage sign-in accounts, roles, specific permissions, and branch access scopes.</p>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('admin.users.print', request()->except('page')) }}" target="_blank" rel="noopener" class="btn btn-quiet">Print A4</a>
                @if ($canCreate)
                    <a href="{{ route('admin.users.create') }}" class="btn btn-primary max-sm:w-full max-sm:justify-center">
                        <svg aria-hidden="true" class="size-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2"><path d="M8 3v10M3 8h10"/></svg>
                        Create user
                    </a>
                @endif
            </div>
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
        <form method="GET" action="{{ route('admin.users.index') }}" data-auto-submit class="grid gap-3 rounded-xl border border-rule bg-white p-3 sm:grid-cols-2 lg:grid-cols-5">
            <div class="sm:col-span-2 lg:col-span-2">
                <label for="user-search" class="sr-only">Search users</label>
                <input id="user-search" name="search" type="search" value="{{ $filters['search'] }}" maxlength="100" placeholder="Search by name or email" class="w-full text-sm">
            </div>
            <div>
                <label for="user-role" class="sr-only">Role</label>
                <select id="user-role" name="role" class="w-full text-sm">
                    <option value="">All roles</option>
                    @foreach ($roles as $role)<option value="{{ $role->name }}" @selected($filters['role'] === $role->name)>{{ str($role->name)->replace('-', ' ')->title()->replace('Hr ', 'HR ') }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="user-branch" class="sr-only">Branch</label>
                <select id="user-branch" name="branch_id" class="w-full text-sm">
                    <option value="">All branches</option>
                    @foreach ($branches as $branch)<option value="{{ $branch->id }}" @selected($filters['branch_id'] === $branch->id)>{{ $branch->name }}</option>@endforeach
                </select>
            </div>
            <div class="flex gap-2">
                <label for="user-status" class="sr-only">Status</label>
                <select id="user-status" name="status" class="w-full text-sm">
                    <option value="">All statuses</option>
                    <option value="active" @selected($filters['status'] === 'active')>Active</option>
                    <option value="inactive" @selected($filters['status'] === 'inactive')>Inactive</option>
                </select>
                @if ($activeFilters->isNotEmpty())
                    <a href="{{ route('admin.users.index') }}" class="btn btn-quiet shrink-0 text-xs">Clear</a>
                @endif
            </div>
            <noscript><button class="btn btn-quiet">Search</button></noscript>
        </form>

        <section class="overflow-hidden rounded-xl border border-rule bg-white">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-rule bg-slate-50 text-xs font-semibold uppercase tracking-wide text-ink-soft max-md:hidden">
                        <tr>
                            <th class="px-4 py-2.5">User</th>
                            <th class="px-4 py-2.5">Roles &amp; specific access</th>
                            <th class="px-4 py-2.5">Branch access</th>
                            <th class="px-4 py-2.5">Status</th>
                            <th class="px-4 py-2.5 text-right"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-rule">
                        @forelse ($users as $managedUser)
                            @php $directPerms = $managedUser->permissions; @endphp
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
                                            @if ($directPerms->isEmpty())
                                                <span class="text-xs text-ink-soft">No roles</span>
                                            @endif
                                        @endforelse
                                        @if ($directPerms->isNotEmpty())
                                            <span class="rounded-md border border-hazri-200 bg-hazri-50 px-2 py-0.5 text-xs font-medium text-hazri-800" title="{{ $directPerms->pluck('name')->join(', ') }}">
                                                +{{ $directPerms->count() }} specific
                                            </span>
                                        @endif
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
                                <td class="whitespace-nowrap px-4 py-3 text-right max-md:col-span-2 max-md:p-0 max-md:pt-1 max-md:text-left">
                                    @if ($managedUser->is($me))
                                        <span class="text-xs text-ink-soft">Current account</span>
                                    @else
                                        <div class="inline-flex flex-wrap items-center gap-1.5">
                                            @if ($canRoles)
                                                <button type="button" class="btn btn-quiet px-2.5 py-1.5 text-xs"
                                                    data-user-access
                                                    data-action="{{ route('admin.users.roles.update', $managedUser) }}"
                                                    data-name="{{ $managedUser->name }}"
                                                    data-email="{{ $managedUser->email }}"
                                                    data-roles='@json($managedUser->roles->pluck("id")->values())'
                                                    data-perms='@json($directPerms->pluck("id")->values())'
                                                    data-branches='@json($managedUser->branches->pluck("id")->values())'>
                                                    Edit access
                                                </button>
                                            @endif
                                            @if ($canStatus)
                                                <form method="POST" action="{{ route('admin.users.status.update', $managedUser) }}"
                                                    data-confirm="{{ $managedUser->is_active ? 'Deactivate' : 'Activate' }} {{ $managedUser->name }}?">
                                                    @csrf @method('PATCH')
                                                    <input type="hidden" name="is_active" value="{{ $managedUser->is_active ? '0' : '1' }}">
                                                    <button class="btn btn-quiet px-2.5 py-1.5 text-xs {{ $managedUser->is_active ? 'text-red-700 hover:bg-red-50' : '' }}">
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

    {{-- Edit access drawer (Roles + Specific Permissions + Branch Access) --}}
    @if ($canRoles)
        <dialog id="user-access-drawer" data-dialog aria-labelledby="ua-title" class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-2xl border-l border-rule bg-white p-0 text-ink shadow-2xl">
            <form method="POST" action="#" class="flex h-full flex-col" data-ua-form data-role-perms='@json($rolePermsMap)'>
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
                <div class="flex-1 space-y-6 overflow-y-auto px-5 py-5">
                    <fieldset>
                        <legend class="text-sm font-semibold">Roles</legend>
                        <div class="mt-2 grid gap-2 sm:grid-cols-2">
                            @foreach ($roles as $role)
                                <label class="flex cursor-pointer items-center justify-between gap-2 rounded-lg border border-rule px-3 py-2 text-sm hover:bg-slate-50 has-[:checked]:border-hazri-600 has-[:checked]:bg-hazri-50">
                                    <span class="flex items-center gap-2.5">
                                        <input type="checkbox" name="role_ids[]" value="{{ $role->id }}" data-ua-role>
                                        <span class="font-medium">{{ str($role->name)->replace('-', ' ')->title()->replace('Hr ', 'HR ') }}</span>
                                    </span>
                                    <span class="text-xs text-ink-soft">{{ $role->permissions->count() }}</span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>

                    <fieldset>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <legend class="text-sm font-semibold">Specific permissions</legend>
                                <p class="text-xs text-ink-soft">Grant extra permissions directly, or customize access without a full role.</p>
                            </div>
                            <input type="search" placeholder="Filter permissions…" data-ua-perm-filter class="w-full text-xs sm:w-48">
                        </div>
                        <div class="mt-3 space-y-3 rounded-xl border border-rule bg-slate-50/50 p-3 max-h-64 overflow-y-auto">
                            @foreach ($permissionGroups as $group => $perms)
                                <div data-ua-perm-group>
                                    <p class="text-[0.7rem] font-semibold uppercase tracking-wide text-ink-soft">{{ $group }}</p>
                                    <div class="mt-1 grid gap-1.5 sm:grid-cols-2">
                                        @foreach ($perms as $perm)
                                            <label data-ua-perm-item="{{ strtolower($perm->name) }}" class="flex cursor-pointer items-center justify-between gap-2 rounded-lg border border-rule bg-white px-2.5 py-1.5 text-xs hover:bg-slate-50 has-[:checked]:border-hazri-600 has-[:checked]:bg-hazri-50">
                                                <span class="flex items-center gap-2 min-w-0">
                                                    <input type="checkbox" name="permission_ids[]" value="{{ $perm->id }}" data-ua-perm="{{ $perm->id }}">
                                                    <span class="truncate font-mono text-[0.72rem]">{{ $perm->name }}</span>
                                                </span>
                                                <span data-ua-via="{{ $perm->id }}" hidden class="shrink-0 rounded bg-slate-100 px-1.5 py-0.5 text-[0.65rem] font-medium text-ink-soft">via role</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </fieldset>

                    <fieldset>
                        <div class="flex items-center justify-between">
                            <legend class="text-sm font-semibold">Branch access</legend>
                            <div class="flex gap-3 text-xs">
                                <button type="button" data-ua-branch-all class="font-medium text-hazri-800 hover:underline">Select all</button>
                                <button type="button" data-ua-branch-none class="text-ink-soft hover:underline">Clear</button>
                            </div>
                        </div>
                        <p class="mt-0.5 text-xs text-ink-soft">Required for roles/permissions viewing employees, except Super Admin and HR Admin.</p>
                        <div class="mt-2 grid gap-2 sm:grid-cols-2">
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
            const permBoxes = [...uaDialog.querySelectorAll('[data-ua-perm]')];
            const branchBoxes = [...uaDialog.querySelectorAll('[data-ua-branch]')];
            const rolePerms = JSON.parse(form?.dataset.rolePerms || '{}');

            const syncInherited = () => {
                const inherited = new Set();
                roleBoxes.filter((b) => b.checked).forEach((b) => {
                    (rolePerms[b.value] || []).forEach((pid) => inherited.add(String(pid)));
                });
                uaDialog.querySelectorAll('[data-ua-via]').forEach((badge) => {
                    badge.hidden = !inherited.has(badge.dataset.uaVia);
                });
            };
            roleBoxes.forEach((b) => b.addEventListener('change', syncInherited));

            document.querySelectorAll('[data-user-access]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    form.action = btn.dataset.action || '#';
                    if (sub) sub.textContent = `${btn.dataset.name} · ${btn.dataset.email}`;
                    const rIds = new Set(JSON.parse(btn.dataset.roles || '[]').map(Number));
                    const pIds = new Set(JSON.parse(btn.dataset.perms || '[]').map(Number));
                    const bIds = new Set(JSON.parse(btn.dataset.branches || '[]').map(Number));
                    roleBoxes.forEach((b) => { b.checked = rIds.has(Number(b.value)); });
                    permBoxes.forEach((b) => { b.checked = pIds.has(Number(b.value)); });
                    branchBoxes.forEach((b) => { b.checked = bIds.has(Number(b.value)); });
                    syncInherited();
                    uaDialog.showModal();
                });
            });

            uaDialog.querySelector('[data-ua-perm-filter]')?.addEventListener('input', (e) => {
                const q = e.target.value.trim().toLowerCase();
                uaDialog.querySelectorAll('[data-ua-perm-group]').forEach((grp) => {
                    let any = false;
                    grp.querySelectorAll('[data-ua-perm-item]').forEach((item) => {
                        const match = q === '' || item.dataset.uaPermItem.includes(q);
                        item.hidden = !match;
                        if (match) any = true;
                    });
                    grp.hidden = !any;
                });
            });
            uaDialog.querySelector('[data-ua-branch-all]')?.addEventListener('click', () => branchBoxes.forEach((b) => { b.checked = true; }));
            uaDialog.querySelector('[data-ua-branch-none]')?.addEventListener('click', () => branchBoxes.forEach((b) => { b.checked = false; }));
        }
    </script>
@endpush
