@extends('layouts.app')

@section('title', 'System status')
@section('heading', 'System status')

@section('content')
    @php
        $badge = ['ok' => 'bg-emerald-50 text-emerald-800', 'warn' => 'bg-amber-50 text-amber-800', 'fail' => 'bg-red-50 text-red-800'];
        $word = ['ok' => 'OK', 'warn' => 'Check', 'fail' => 'Fix'];
    @endphp

    <section class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-7">
        <h2 class="text-lg font-semibold">Production readiness</h2>
        <p class="mt-1 text-sm text-slate-600">
            These checks ran in the web server's PHP just now. Run <code class="rounded bg-slate-100 px-1">php artisan hazri:preflight</code> to check the command-line PHP too.
            This request arrived over {{ $secureRequest ? 'HTTPS' : 'plain HTTP' }}.
        </p>
        <p class="mt-3 flex flex-wrap gap-2 text-sm">
            @foreach (['fail', 'warn', 'ok'] as $status)
                <span class="rounded-full px-2.5 py-1 text-xs font-medium {{ $badge[$status] }}">{{ $counts[$status] ?? 0 }} {{ $word[$status] }}</span>
            @endforeach
        </p>
    </section>

    <div class="mt-5 grid gap-5 lg:grid-cols-2">
        @foreach ($groups as $group => $checks)
            <section class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-6">
                <h2 class="font-semibold">{{ $group }}</h2>
                <ul class="mt-3 divide-y divide-slate-100 text-sm">
                    @foreach ($checks as $check)
                        <li class="flex items-start justify-between gap-3 py-2.5">
                            <span>
                                <span class="font-medium text-slate-900">{{ $check['label'] }}</span>
                                <span class="block text-slate-600">{{ $check['detail'] }}</span>
                            </span>
                            <span class="shrink-0 rounded-full px-2.5 py-1 text-xs font-medium {{ $badge[$check['status']] }}">{{ $word[$check['status']] }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>
@endsection
