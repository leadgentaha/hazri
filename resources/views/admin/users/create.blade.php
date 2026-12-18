@extends('layouts.app')

@section('title', 'Create user')
@section('heading', 'Create user')

@section('content')
    @php
        $selectedRoleIds = collect(old('role_ids', []))->map(fn ($id) => (int) $id)->all();
        $selectedPermIds = collect(old('permission_ids', []))->map(fn ($id) => (int) $id)->all();
        $selectedBranchIds = collect(old('branch_ids', []))->map(fn ($id) => (int) $id)->all();
        $passwordMode = old('password_mode', 'invite');
        $field = fn (string $name) => \App\Support\FieldState::attributes($errors, $name);
        $rolePermsMap = $roles->mapWithKeys(fn ($r) => [$r->id => $r->permissions->pluck('id')->all()])->all();
    @endphp

    <div class="space-y-5">
        <div>
            <a href="{{ route('admin.users.index') }}" class="text-sm font-medium text-hazri-800 hover:text-ink">← Back to users</a>
        </div>

        <section class="max-w-4xl rounded-xl border border-rule bg-white p-5 sm:p-8">
            <h2 class="text-base font-bold text-ink">New user account &amp; access</h2>
            <p class="mt-1 text-sm text-ink-soft">Assign one or more roles, grant specific extra permissions, and scope which branches this person can access.</p>

            @if ($errors->any())
                <div role="alert" class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                    <ul class="list-inside list-disc space-y-1">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif

            <form method="POST" action="{{ route('admin.users.store') }}" class="mt-6 space-y-6" data-user-access-form data-role-perms='@json($rolePermsMap)'>
                @csrf
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="name" class="text-sm font-medium">Full name</label>
                        <input id="name" name="name" type="text" value="{{ old('name') }}" required maxlength="255" autocomplete="name" {!! $field('name') !!} class="mt-1 w-full text-sm">
                        <x-field-error name="name" />
                    </div>
                    <div>
                        <label for="email" class="text-sm font-medium">Email address</label>
                        <input id="email" name="email" type="email" value="{{ old('email') }}" required maxlength="255" autocomplete="email" {!! $field('email') !!} class="mt-1 w-full text-sm">
                        <x-field-error name="email" />
                    </div>
                </div>

                {{-- Password mode --}}
                <fieldset class="rounded-xl border border-rule bg-slate-50/60 p-4">
                    <legend class="px-1 text-sm font-semibold">Sign-in setup</legend>
                    <div class="mt-2 grid gap-2.5 sm:grid-cols-2">
                        <label class="flex cursor-pointer items-start gap-2.5 rounded-lg border border-rule bg-white p-3 text-sm has-[:checked]:border-hazri-600 has-[:checked]:bg-hazri-50">
                            <input type="radio" name="password_mode" value="invite" @checked($passwordMode === 'invite') data-pw-mode class="mt-0.5">
                            <span>
                                <span class="block font-medium">Send setup link by email</span>
                                <span class="block text-xs text-ink-soft">User chooses their own password.</span>
                            </span>
                        </label>
                        <label class="flex cursor-pointer items-start gap-2.5 rounded-lg border border-rule bg-white p-3 text-sm has-[:checked]:border-hazri-600 has-[:checked]:bg-hazri-50">
                            <input type="radio" name="password_mode" value="manual" @checked($passwordMode === 'manual') data-pw-mode class="mt-0.5">
                            <span>
                                <span class="block font-medium">Set initial password now</span>
                                <span class="block text-xs text-ink-soft">Ready to sign in immediately.</span>
                            </span>
                        </label>
                    </div>
                    <div class="mt-3 grid gap-4 sm:grid-cols-2" data-pw-fields @if ($passwordMode !== 'manual') hidden @endif>
                        <div>
                            <label for="pw" class="text-sm font-medium">Initial password</label>
                            <input id="pw" name="password" type="password" minlength="8" autocomplete="new-password" {!! $field('password') !!} class="mt-1 w-full text-sm">
                            <x-field-error name="password" />
                        </div>
                        <div>
                            <label for="pw-confirm" class="text-sm font-medium">Confirm password</label>
                            <input id="pw-confirm" name="password_confirmation" type="password" minlength="8" autocomplete="new-password" class="mt-1 w-full text-sm">
                        </div>
                    </div>
                </fieldset>

                {{-- Roles --}}
                <fieldset>
                    <legend class="text-sm font-semibold">Roles <span class="font-normal text-ink-soft">(optional if specific permissions are selected below)</span></legend>
                    <div class="mt-2 grid gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($roles as $role)
                            <label class="flex cursor-pointer items-start gap-3 rounded-lg border border-rule p-3 hover:bg-slate-50 has-[:checked]:border-hazri-600 has-[:checked]:bg-hazri-50">
                                <input type="checkbox" name="role_ids[]" value="{{ $role->id }}" data-role-check @checked(in_array($role->id, $selectedRoleIds, true)) class="mt-0.5">
                                <span class="min-w-0">
                                    <span class="block text-sm font-medium">{{ str($role->name)->replace('-', ' ')->title()->replace('Hr ', 'HR ') }}</span>
                                    <span class="block text-xs text-ink-soft">{{ $role->permissions->count() }} permissions</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    <x-field-error name="role_ids" />
                    <x-field-error name="role_ids.*" />
                </fieldset>

                {{-- Specific extra permissions --}}
                <fieldset class="rounded-xl border border-rule p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <legend class="text-sm font-semibold">Specific permissions</legend>
                            <p class="text-xs text-ink-soft">Grant individual capabilities on top of roles, or build a custom-access account without a role.</p>
                        </div>
                        <input type="search" placeholder="Filter permissions…" data-perm-filter class="w-full text-xs sm:w-52">
                    </div>
                    <div class="mt-4 space-y-4 max-h-80 overflow-y-auto pr-1">
                        @foreach ($permissionGroups as $group => $perms)
                            <div data-perm-group>
                                <p class="text-xs font-semibold uppercase tracking-wide text-ink-soft">{{ $group }}</p>
                                <div class="mt-1.5 grid gap-1.5 sm:grid-cols-2 lg:grid-cols-3">
                                    @foreach ($perms as $perm)
                                        <label data-perm-item="{{ strtolower($perm->name) }}" class="flex cursor-pointer items-center justify-between gap-2 rounded-lg border border-rule px-2.5 py-2 text-xs hover:bg-slate-50 has-[:checked]:border-hazri-600 has-[:checked]:bg-hazri-50">
                                            <span class="flex items-center gap-2 min-w-0">
                                                <input type="checkbox" name="permission_ids[]" value="{{ $perm->id }}" data-perm-check="{{ $perm->id }}" @checked(in_array($perm->id, $selectedPermIds, true))>
                                                <span class="truncate font-mono text-[0.72rem]">{{ $perm->name }}</span>
                                            </span>
                                            <span data-via-role="{{ $perm->id }}" hidden class="shrink-0 rounded bg-slate-100 px-1.5 py-0.5 text-[0.65rem] font-medium text-ink-soft">via role</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <x-field-error name="permission_ids" />
                    <x-field-error name="permission_ids.*" />
                </fieldset>

                {{-- Branch access --}}
                <fieldset>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <legend class="text-sm font-semibold">Branch access</legend>
                            <p class="mt-0.5 text-xs text-ink-soft">Required for roles/permissions that view employee records, except Super Admin and HR Admin.</p>
                        </div>
                        @if ($branches->isNotEmpty())
                            <div class="flex gap-2 text-xs">
                                <button type="button" data-branch-all class="font-medium text-hazri-800 hover:underline">Select all</button>
                                <button type="button" data-branch-none class="text-ink-soft hover:underline">Clear</button>
                            </div>
                        @endif
                    </div>
                    @if ($branches->isEmpty())
                        <p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">Create a branch in Organization before assigning branch-scoped access.</p>
                    @else
                        <div class="mt-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach ($branches as $branch)
                                <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-rule p-3 text-sm hover:bg-slate-50 has-[:checked]:border-hazri-600 has-[:checked]:bg-hazri-50">
                                    <input type="checkbox" name="branch_ids[]" value="{{ $branch->id }}" data-branch-check @checked(in_array($branch->id, $selectedBranchIds, true))>
                                    <span>{{ $branch->name }} <span class="text-xs text-ink-soft">({{ $branch->code }})</span></span>
                                </label>
                            @endforeach
                        </div>
                    @endif
                    <x-field-error name="branch_ids" />
                    <x-field-error name="branch_ids.*" />
                </fieldset>

                <div class="flex flex-wrap gap-3 border-t border-rule pt-5">
                    <button type="submit" class="btn btn-primary max-sm:w-full max-sm:justify-center">Create user</button>
                    <a href="{{ route('admin.users.index') }}" class="btn btn-quiet max-sm:w-full max-sm:justify-center">Cancel</a>
                </div>
            </form>
        </section>
    </div>
@endsection

@push('scripts')
    <script>
        document.querySelectorAll('[data-pw-mode]').forEach((radio) => {
            radio.addEventListener('change', () => {
                const fields = document.querySelector('[data-pw-fields]');
                const isManual = document.querySelector('[data-pw-mode]:checked')?.value === 'manual';
                if (fields) fields.hidden = !isManual;
                fields?.querySelectorAll('input').forEach((inp) => { inp.required = isManual; });
            });
        });

        const accessForm = document.querySelector('[data-user-access-form]');
        if (accessForm) {
            const rolePerms = JSON.parse(accessForm.dataset.rolePerms || '{}');
            const syncViaRole = () => {
                const inherited = new Set();
                accessForm.querySelectorAll('[data-role-check]:checked').forEach((cb) => {
                    (rolePerms[cb.value] || []).forEach((pid) => inherited.add(String(pid)));
                });
                accessForm.querySelectorAll('[data-via-role]').forEach((badge) => {
                    badge.hidden = !inherited.has(badge.dataset.viaRole);
                });
            };
            accessForm.querySelectorAll('[data-role-check]').forEach((cb) => cb.addEventListener('change', syncViaRole));
            syncViaRole();

            accessForm.querySelector('[data-perm-filter]')?.addEventListener('input', (e) => {
                const q = e.target.value.trim().toLowerCase();
                accessForm.querySelectorAll('[data-perm-group]').forEach((grp) => {
                    let any = false;
                    grp.querySelectorAll('[data-perm-item]').forEach((item) => {
                        const match = q === '' || item.dataset.permItem.includes(q);
                        item.hidden = !match;
                        if (match) any = true;
                    });
                    grp.hidden = !any;
                });
            });

            accessForm.querySelector('[data-branch-all]')?.addEventListener('click', () => {
                accessForm.querySelectorAll('[data-branch-check]').forEach((b) => { b.checked = true; });
            });
            accessForm.querySelector('[data-branch-none]')?.addEventListener('click', () => {
                accessForm.querySelectorAll('[data-branch-check]').forEach((b) => { b.checked = false; });
            });
        }
    </script>
@endpush
