@extends('layouts.app')

@section('title', 'My account')
@section('heading', 'My account')

@section('content')
    @if (session('status'))
        <div role="status" class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ session('status') }}
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-7">
            <h2 class="text-lg font-semibold">Profile</h2>
            <dl class="mt-4 space-y-3 text-sm">
                <div><dt class="text-slate-500">Name</dt><dd class="font-medium text-slate-900">{{ $user->name }}</dd></div>
                <div><dt class="text-slate-500">Email</dt><dd class="font-medium text-slate-900">{{ $user->email }}</dd></div>
                <div><dt class="text-slate-500">Roles</dt><dd class="font-medium text-slate-900">{{ $user->getRoleNames()->map(fn ($role) => str($role)->replace('-', ' ')->ucfirst())->join(', ') ?: 'None' }}</dd></div>
            </dl>
            <p class="mt-4 text-sm text-slate-600">An administrator changes names, emails and roles from User management.</p>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-7">
            <h2 class="text-lg font-semibold">Change password</h2>
            <p class="mt-1 text-sm text-slate-600">Use at least 12 characters. Other devices signed in to this account will be signed out.</p>

            @if ($errors->password->any())
                <div role="alert" class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                    {{ $errors->password->first() }}
                </div>
            @endif

            <form method="POST" action="{{ route('account.password.update') }}" class="mt-5 space-y-4">
                @csrf
                @method('PUT')
                @foreach ([['current_password', 'Current password', 'current-password'], ['password', 'New password', 'new-password'], ['password_confirmation', 'Confirm new password', 'new-password']] as [$name, $label, $autocomplete])
                    <div>
                        <label for="{{ $name }}" class="block text-sm font-medium text-slate-700">{{ $label }}</label>
                        <input id="{{ $name }}" name="{{ $name }}" type="password" required autocomplete="{{ $autocomplete }}" @if ($name !== 'current_password') minlength="12" @endif
                            class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-hazri-600 focus:outline-none focus:ring-2 focus:ring-hazri-100">
                    </div>
                @endforeach
                <button type="submit" class="inline-flex items-center justify-center rounded-lg bg-hazri-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-hazri-800">
                    Change password
                </button>
            </form>
        </section>
    </div>
@endsection
