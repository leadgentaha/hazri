@extends('layouts.guest')

@section('title', 'Sign in')

@section('content')
    <section class="rounded-2xl border border-slate-200 bg-white p-7 shadow-sm sm:p-9">
        <div class="mb-8">
            <span class="mb-5 flex size-11 items-center justify-center rounded-xl bg-hazri-700 text-lg font-bold text-white">H</span>
            <p class="text-sm font-medium text-hazri-800">Welcome to Hazri</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight">Sign in to your account</h1>
            <p class="mt-2 text-sm leading-6 text-slate-600">Use the account provided by your system administrator.</p>
        </div>

        @if (session('status'))
            <div role="status" class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                {{ session('status') }}
            </div>
        @endif

        <form method="POST" action="{{ route('login.store') }}" class="space-y-5">
            @csrf
            <div>
                <label for="email" class="mb-1.5 block text-sm font-medium text-slate-700">Email address</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus
                    class="block w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-hazri-600 focus:ring-2 focus:ring-hazri-600/20">
                @error('email')
                    <p class="mt-1.5 text-sm text-rose-700">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password" class="mb-1.5 block text-sm font-medium text-slate-700">Password</label>
                <input id="password" name="password" type="password" autocomplete="current-password" required
                    class="block w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-hazri-600 focus:ring-2 focus:ring-hazri-600/20">
                @error('password')
                    <p class="mt-1.5 text-sm text-rose-700">{{ $message }}</p>
                @enderror
            </div>

            <label for="remember" class="flex items-center gap-2 text-sm text-slate-600">
                <input id="remember" name="remember" type="checkbox" value="1" class="size-4 rounded border-slate-300 text-hazri-700 focus:ring-hazri-600">
                Remember me
            </label>

            <button type="submit" class="w-full rounded-lg bg-hazri-700 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-hazri-800 focus:outline-none focus:ring-2 focus:ring-hazri-600 focus:ring-offset-2">
                Sign in
            </button>
        </form>

        <p class="mt-5 text-center text-sm">
            <a href="{{ route('password.request') }}" class="font-medium text-hazri-800 underline-offset-4 hover:underline">Forgot your password?</a>
        </p>
    </section>
@endsection
