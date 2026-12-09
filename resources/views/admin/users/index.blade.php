@extends('layouts.app')

@section('title', 'User management')
@section('heading', 'User management')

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

    <section class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-7">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
            <div>
                <h2 class="text-lg font-semibold">Accounts</h2>
                <p class="mt-1 text-sm text-slate-600">Manage sign-in access and application roles.</p>
            </div>
            @can('users.manage')
                @can('roles.manage')
                    <a href="{{ route('admin.users.create') }}" class="inline-flex items-center justify-center rounded-lg bg-teal-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-teal-800">
                        Create user
                    </a>
                @endcan
            @endcan
        </div>

        <form method="GET" action="{{ route('admin.users.index') }}" class="mt-5 flex flex-col gap-2 sm:flex-row">
            <label for="search" class="sr-only">Search users</label>
            <input id="search" name="search" type="search" value="{{ request('search') }}" maxlength="100" placeholder="Search by name or email"
                class="min-w-0 flex-1 rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-100">
            <button type="submit" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50">Search</button>
        </form>

        <div class="mt-5 overflow-x-auto">
            <table class="w-full min-w-[760px] text-left text-sm">
                <thead class="border-b border-slate-200 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th scope="col" class="px-3 py-3 font-medium">User</th>
                        <th scope="col" class="px-3 py-3 font-medium">Status</th>
                        <th scope="col" class="px-3 py-3 font-medium">Roles</th>
                        <th scope="col" class="px-3 py-3 font-medium">Access</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($users as $managedUser)
                        <tr>
                            <td class="px-3 py-4 align-top">
                                <p class="font-medium text-slate-900">{{ $managedUser->name }}</p>
                                <p class="mt-1 text-slate-500">{{ $managedUser->email }}</p>
                            </td>
                            <td class="px-3 py-4 align-top">
                                <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-medium {{ $managedUser->is_active ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                                    {{ $managedUser->is_active ? 'Active' : 'Inactive' }}
                                </span>
                            </td>
                            <td class="px-3 py-4 align-top">
                                @can('roles.manage')
                                    <form method="POST" action="{{ route('admin.users.roles.update', $managedUser) }}" class="space-y-2">
                                        @csrf
                                        @method('PATCH')
                                        <div class="flex flex-wrap gap-x-3 gap-y-2">
                                            @foreach ($roles as $role)
                                                <label class="inline-flex items-center gap-1.5 text-xs text-slate-700">
                                                    <input type="checkbox" name="role_ids[]" value="{{ $role->id }}"
                                                        @checked($managedUser->roles->contains('id', $role->id))
                                                        class="size-3.5 rounded border-slate-300 text-teal-700 focus:ring-teal-600">
                                                    {{ str($role->name)->replace('-', ' ')->title() }}
                                                </label>
                                            @endforeach
                                        </div>
                                        <details class="text-xs">
                                            <summary class="cursor-pointer font-medium text-slate-600">Branch access</summary>
                                            <div class="mt-2 flex flex-wrap gap-x-3 gap-y-2">
                                                @foreach ($branches as $branch)
                                                    <label class="inline-flex items-center gap-1.5 text-xs text-slate-700">
                                                        <input type="checkbox" name="branch_ids[]" value="{{ $branch->id }}"
                                                            @checked($managedUser->branches->contains('id', $branch->id))
                                                            class="size-3.5 rounded border-slate-300 text-teal-700 focus:ring-teal-600">
                                                        {{ $branch->name }}
                                                    </label>
                                                @endforeach
                                            </div>
                                        </details>
                                        @unless ($managedUser->is(auth()->user()))
                                            <button type="submit" class="text-xs font-semibold text-teal-800 hover:text-teal-950">Save roles</button>
                                        @else
                                            <p class="text-xs text-slate-500">Your own roles cannot be changed here.</p>
                                        @endunless
                                    </form>
                                @else
                                    <div class="flex flex-wrap gap-1.5">
                                        @forelse ($managedUser->roles as $role)
                                            <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs text-slate-700">{{ str($role->name)->replace('-', ' ')->title() }}</span>
                                        @empty
                                            <span class="text-slate-500">No roles</span>
                                        @endforelse
                                    </div>
                                @endcan
                            </td>
                            <td class="px-3 py-4 align-top">
                                @can('users.manage')
                                    @if ($managedUser->is(auth()->user()))
                                        <span class="text-xs text-slate-500">Current account</span>
                                    @else
                                        <form method="POST" action="{{ route('admin.users.status.update', $managedUser) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="is_active" value="{{ $managedUser->is_active ? '0' : '1' }}">
                                            <button type="submit" class="text-xs font-semibold {{ $managedUser->is_active ? 'text-red-700 hover:text-red-900' : 'text-teal-800 hover:text-teal-950' }}">
                                                {{ $managedUser->is_active ? 'Deactivate' : 'Activate' }}
                                            </button>
                                        </form>
                                    @endif
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-3 py-10 text-center text-slate-500">No users match your search.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-5">{{ $users->links() }}</div>
    </section>
@endsection
