@extends('layouts.app')

@section('title', 'Dashboard')
@section('heading', 'Dashboard')

@section('content')
    <section class="rounded-2xl border border-slate-200 bg-white p-6 sm:p-8">
        <p class="text-sm font-medium text-teal-800">Your HR workspace</p>
        <h2 class="mt-1 text-xl font-semibold tracking-tight">Welcome, {{ $user->name }}</h2>
        <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-600">
            Hazri is being set up for your organization. Employee, attendance, leave and payroll records will appear here as those modules are implemented.
        </p>
        <div class="mt-6 border-t border-slate-100 pt-5">
            <h3 class="text-sm font-semibold text-slate-800">Your access</h3>
            <div class="mt-3 flex flex-wrap gap-2">
                @forelse ($user->getRoleNames() as $role)
                    <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-medium capitalize text-slate-700">
                        {{ str($role)->replace('-', ' ') }}
                    </span>
                @empty
                    <span class="text-sm text-slate-500">No role has been assigned. Contact your system administrator.</span>
                @endforelse
            </div>
        </div>
    </section>
@endsection
