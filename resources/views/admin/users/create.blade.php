@extends('layouts.app')

@section('title', 'Create user')
@section('heading', 'Create user')

@section('content')
    @php($selectedRoleIds = collect(old('role_ids', []))->map(fn ($id) => (int) $id)->all())
    @php($selectedBranchIds = collect(old('branch_ids', []))->map(fn ($id) => (int) $id)->all())

    <div class="mb-6">
        <a href="{{ route('admin.users.index') }}" class="text-sm font-medium text-hazri-800 hover:text-hazri-800">← Back to users</a>
    </div>

    <section class="max-w-3xl rounded-2xl border border-slate-200 bg-white p-6 sm:p-8">
        <p class="text-sm leading-6 text-slate-600">
            A random password will be generated. The new user must use the emailed setup link to choose their password.
        </p>

        @if ($errors->any())
            <div role="alert" class="mt-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                <ul class="list-inside list-disc space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('admin.users.store') }}" class="mt-6 space-y-6">
            @csrf
            <div>
                <label for="name" class="mb-1.5 block text-sm font-medium text-slate-700">Full name</label>
                <input id="name" name="name" type="text" value="{{ old('name') }}" required maxlength="255" autocomplete="name"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-hazri-600 focus:outline-none focus:ring-2 focus:ring-hazri-100">
                @error('name') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="email" class="mb-1.5 block text-sm font-medium text-slate-700">Email address</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required maxlength="255" autocomplete="email"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-hazri-600 focus:outline-none focus:ring-2 focus:ring-hazri-100">
                @error('email') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>

            <fieldset>
                <legend class="text-sm font-medium text-slate-700">Roles</legend>
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    @foreach ($roles as $role)
                        <label class="flex items-start gap-3 rounded-lg border border-slate-200 p-3">
                            <input type="checkbox" name="role_ids[]" value="{{ $role->id }}"
                                @checked(in_array($role->id, $selectedRoleIds, true))
                                class="mt-0.5 size-4 rounded border-slate-300 text-hazri-700 focus:ring-hazri-600">
                            <span>
                                <span class="block text-sm font-medium text-slate-800">{{ str($role->name)->replace('-', ' ')->title() }}</span>
                                <span class="mt-0.5 block text-xs text-slate-500">{{ $role->name }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                @error('role_ids') <p class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
                @error('role_ids.*') <p class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
            </fieldset>

            <fieldset>
                <legend class="text-sm font-medium text-slate-700">Branch access</legend>
                <p class="mt-1 text-xs leading-5 text-slate-500">Required for roles that can view employee records, except Super Admin and HR Admin.</p>
                @if ($branches->isEmpty())
                    <p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">Create a branch in Organization before assigning branch-scoped access.</p>
                @else
                    <div class="mt-3 grid gap-2 sm:grid-cols-2">
                        @foreach ($branches as $branch)
                            <label class="inline-flex items-center gap-2 rounded-lg border border-slate-200 p-3 text-sm text-slate-700">
                                <input type="checkbox" name="branch_ids[]" value="{{ $branch->id }}"
                                    @checked(in_array($branch->id, $selectedBranchIds, true))
                                    class="size-4 rounded border-slate-300 text-hazri-700 focus:ring-hazri-600">
                                <span>{{ $branch->name }} <span class="text-xs text-slate-500">({{ $branch->code }})</span></span>
                            </label>
                        @endforeach
                    </div>
                @endif
                @error('branch_ids') <p class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
                @error('branch_ids.*') <p class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
            </fieldset>

            <div class="flex flex-wrap gap-3 border-t border-slate-100 pt-5">
                <button type="submit" class="rounded-lg bg-hazri-700 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-hazri-800 focus:outline-none focus:ring-2 focus:ring-hazri-600 focus:ring-offset-2">
                    Create user and send setup link
                </button>
                <a href="{{ route('admin.users.index') }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50">Cancel</a>
            </div>
        </form>
    </section>
@endsection
