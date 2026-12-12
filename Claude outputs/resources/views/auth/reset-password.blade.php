@extends('layouts.guest')

@section('title', 'Choose a new password')

@section('content')
    <section class="rounded-2xl border border-slate-200 bg-white p-7 shadow-sm sm:p-9">
        <a href="{{ route('login') }}" class="text-sm font-medium text-hazri-800 underline-offset-4 hover:underline">Back to sign in</a>
        <h1 class="mt-6 text-2xl font-semibold tracking-tight">Choose a new password</h1>
        <p class="mt-2 text-sm leading-6 text-slate-600">Choose a password with at least 12 characters.</p>

        <form method="POST" action="{{ route('password.store') }}" class="mt-6 space-y-5">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <div>
                <label for="email" class="mb-1.5 block text-sm font-medium text-slate-700">Email address</label>
                <input id="email" name="email" type="email" value="{{ old('email', $email) }}" autocomplete="username" required
                    class="block w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 outline-none transition focus:border-hazri-600 focus:ring-2 focus:ring-hazri-600/20">
                @error('email')
                    <p class="mt-1.5 text-sm text-rose-700">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label for="password" class="mb-1.5 block text-sm font-medium text-slate-700">New password</label>
                <input id="password" name="password" type="password" autocomplete="new-password" required
                    class="block w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 outline-none transition focus:border-hazri-600 focus:ring-2 focus:ring-hazri-600/20">
                @error('password')
                    <p class="mt-1.5 text-sm text-rose-700">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label for="password_confirmation" class="mb-1.5 block text-sm font-medium text-slate-700">Confirm new password</label>
                <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required
                    class="block w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 outline-none transition focus:border-hazri-600 focus:ring-2 focus:ring-hazri-600/20">
            </div>
            <button type="submit" class="w-full rounded-lg bg-hazri-700 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-hazri-800 focus:outline-none focus:ring-2 focus:ring-hazri-600 focus:ring-offset-2">
                Save new password
            </button>
        </form>
    </section>
@endsection
