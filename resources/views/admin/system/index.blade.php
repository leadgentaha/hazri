@extends('layouts.app')

@section('title', 'System status')
@section('heading', 'System status')

@section('content')
    @php
        $stampMap = ['ok' => 'done', 'warn' => 'waiting', 'fail' => 'stopped'];
        $word = ['ok' => 'OK', 'warn' => 'Check', 'fail' => 'Fix'];
    @endphp

    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 class="text-base font-semibold">Production readiness</h2>
                <p class="mt-0.5 text-sm text-ink-soft">
                    Live production readiness checks in web PHP. Run <code class="rounded bg-slate-100 px-1.5 py-0.5 text-xs">php artisan hazri:preflight</code> for CLI checks too.
                </p>
            </div>
            <a href="{{ route('admin.system.index') }}" class="btn btn-quiet">Re-run checks</a>
        </div>

        <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div class="rounded-xl border border-rule bg-white px-4 py-3">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Healthy (OK)</dt>
                <dd class="mt-1 text-2xl font-bold tabular text-emerald-700">{{ $counts['ok'] ?? 0 }}</dd>
            </div>
            <div class="rounded-xl border border-rule bg-white px-4 py-3">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Warnings (Check)</dt>
                <dd class="mt-1 text-2xl font-bold tabular {{ ($counts['warn'] ?? 0) > 0 ? 'text-amber-700' : '' }}">{{ $counts['warn'] ?? 0 }}</dd>
            </div>
            <div class="rounded-xl border border-rule bg-white px-4 py-3">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Action needed (Fix)</dt>
                <dd class="mt-1 text-2xl font-bold tabular {{ ($counts['fail'] ?? 0) > 0 ? 'text-red-700' : '' }}">{{ $counts['fail'] ?? 0 }}</dd>
            </div>
            <div class="rounded-xl border border-rule bg-white px-4 py-3">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Transport</dt>
                <dd class="mt-1 text-lg font-bold">{{ $secureRequest ? 'HTTPS' : 'Plain HTTP' }}</dd>
            </div>
        </dl>

        <div class="grid gap-5 lg:grid-cols-2">
            @foreach ($groups as $group => $checks)
                <section class="overflow-hidden rounded-xl border border-rule bg-white">
                    <header class="border-b border-rule px-5 py-3.5">
                        <h2 class="font-semibold">{{ $group }}</h2>
                    </header>
                    <ul class="divide-y divide-rule text-sm">
                        @foreach ($checks as $check)
                            <li class="flex items-start justify-between gap-3 px-5 py-3">
                                <span class="min-w-0">
                                    <span class="font-medium text-ink">{{ $check['label'] }}</span>
                                    <span class="block text-xs text-ink-soft">{{ $check['detail'] }}</span>
                                </span>
                                <span class="stamp stamp-{{ $stampMap[$check['status']] ?? 'neutral' }} shrink-0">{{ $word[$check['status']] ?? $check['status'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>
    </div>
@endsection
