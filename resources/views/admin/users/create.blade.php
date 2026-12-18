@extends('layouts.app')

@section('title', 'Create user')
@section('heading', 'Create user')

@section('content')
    @php
        $selectedRoleIds = collect(old('role_ids', []))->map(fn ($id) => (int) $id)->all();
        $selectedBranchIds = collect(old('branch_ids', []))->map(fn ($id) => (int) $id)->all();
        $field = fn (string $name) => \App\Support\FieldState::attributes($errors, $name);
    @endphp

    <div class="space-y-5">
        <div>
            <a href="{{ route('admin.users.index') }}" class="text-sm font-medium text-hazri-800 hover:text-ink">← Back to users</a>
        </div>

        <section class="max-w-3xl rounded-xl border border-rule bg-white p-6 sm:p-8">
            <p class="text-sm leading-6 text-ink-soft">
                A random password will be generated. The new user must use the emailed setup link to choose their password.
            </p>

            @if ($errors->any())
                <div role="alert" class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                    <ul class="list-inside list-disc space-y-1">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif

            <form method="POST" action="{{ route('admin.users.store') }}" class="mt-6 space-y-6">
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

                <fieldset>
                    <legend class="text-sm font-semibold">Roles</legend>
                    <div class="mt-2 grid gap-2.5 sm:grid-cols-2">
                        @foreach ($roles as $role)
                            <label class="flex cursor-pointer items-start gap-3 rounded-lg border border-rule p-3 hover:bg-slate-50 has-[:checked]:border-hazri-600 has-[:checked]:bg-hazri-50">
                                <input type="checkbox" name="role_ids[]" value="{{ $role->id }}" @checked(in_array($role->id, $selectedRoleIds, true)) class="mt-0.5">
                                <span>
                                    <span class="block text-sm font-medium">{{ str($role->name)->replace('-', ' ')->title()->replace('Hr ', 'HR ') }}</span>
                                    <span class="block text-xs text-ink-soft">{{ $role->name }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    <x-field-error name="role_ids" />
                    <x-field-error name="role_ids.*" />
                </fieldset>

                <fieldset>
                    <legend class="text-sm font-semibold">Branch access</legend>
                    <p class="mt-0.5 text-xs text-ink-soft">Required for roles that can view employee records, except Super Admin and HR Admin.</p>
                    @if ($branches->isEmpty())
                        <p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">Create a branch in Organization before assigning branch-scoped access.</p>
                    @else
                        <div class="mt-2 grid gap-2 sm:grid-cols-2">
                            @foreach ($branches as $branch)
                                <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-rule p-3 text-sm hover:bg-slate-50 has-[:checked]:border-hazri-600 has-[:checked]:bg-hazri-50">
                                    <input type="checkbox" name="branch_ids[]" value="{{ $branch->id }}" @checked(in_array($branch->id, $selectedBranchIds, true))>
                                    <span>{{ $branch->name }} <span class="text-xs text-ink-soft">({{ $branch->code }})</span></span>
                                </label>
                            @endforeach
                        </div>
                    @endif
                    <x-field-error name="branch_ids" />
                    <x-field-error name="branch_ids.*" />
                </fieldset>

                <div class="flex flex-wrap gap-3 border-t border-rule pt-5">
                    <button type="submit" class="btn btn-primary">Create user and send setup link</button>
                    <a href="{{ route('admin.users.index') }}" class="btn btn-quiet">Cancel</a>
                </div>
            </form>
        </section>
    </div>
@endsection
