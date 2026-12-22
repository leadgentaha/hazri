@extends('layouts.app')

@section('title', 'Audit log')
@section('heading', 'Audit log')

@section('content')
    @php
        $activeFilters = collect($filters)->except('per_page')->filter(fn ($v) => $v !== null && $v !== '');
    @endphp

    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <p class="text-sm text-ink-soft">Record of every create, change, approval, and export in Hazri, newest first.</p>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('admin.audit.export', request()->except('page')) }}" class="btn btn-quiet">
                    <svg aria-hidden="true" class="size-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M8 2.5v8M4.5 7 8 10.5 11.5 7M3 13.5h10"/></svg>
                    Export CSV
                </a>
                <a href="{{ route('admin.audit.print', request()->except('page')) }}" target="_blank" rel="noopener" class="btn btn-quiet">Print A4</a>
                @can('settings.manage')
                    <details class="relative" data-menu>
                        <summary class="btn btn-quiet cursor-pointer list-none text-red-700 hover:bg-red-50 [&::-webkit-details-marker]:hidden">
                            Clear logs
                            <svg aria-hidden="true" class="size-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 6l4 4 4-4"/></svg>
                        </summary>
                        <div class="absolute right-0 z-20 mt-1 w-64 overflow-hidden rounded-xl border border-rule bg-white p-1 shadow-lg">
                            <form method="POST" action="{{ route('admin.audit.clear') }}" data-confirm="Remove audit log entries older than 90 days? This cannot be undone." data-confirm-title="Clear logs older than 90 days?" data-confirm-button="Clear logs" data-confirm-tone="danger">
                                @csrf @method('DELETE')
                                <input type="hidden" name="older_than_days" value="90">
                                <button class="block w-full rounded-lg px-3 py-2 text-left text-sm hover:bg-hazri-50">
                                    <span class="font-semibold">Older than 90 days</span>
                                    <span class="block text-xs text-ink-soft">Keep the last 3 months</span>
                                </button>
                            </form>
                            <form method="POST" action="{{ route('admin.audit.clear') }}" data-confirm="Remove audit log entries older than 30 days? This cannot be undone." data-confirm-title="Clear logs older than 30 days?" data-confirm-button="Clear logs" data-confirm-tone="danger">
                                @csrf @method('DELETE')
                                <input type="hidden" name="older_than_days" value="30">
                                <button class="block w-full rounded-lg px-3 py-2 text-left text-sm hover:bg-hazri-50">
                                    <span class="font-semibold">Older than 30 days</span>
                                    <span class="block text-xs text-ink-soft">Keep the last 30 days</span>
                                </button>
                            </form>
                            <form method="POST" action="{{ route('admin.audit.clear') }}" data-confirm="Clear ALL audit log entries? This will remove all existing history and record a single cleanup entry." data-confirm-title="Clear all audit logs?" data-confirm-button="Clear all logs" data-confirm-tone="danger">
                                @csrf @method('DELETE')
                                <input type="hidden" name="older_than_days" value="0">
                                <button class="block w-full rounded-lg px-3 py-2 text-left text-sm text-red-700 hover:bg-red-50">
                                    <span class="font-semibold">Clear all logs</span>
                                    <span class="block text-xs text-ink-soft">Delete all entries now</span>
                                </button>
                            </form>
                        </div>
                    </details>
                @endcan
            </div>
        </div>

        @if (session('status'))
            <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif

        {{-- Summary stats --}}
        <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div class="rounded-xl border border-rule bg-white px-4 py-3">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Total entries</dt>
                <dd class="mt-1 text-2xl font-bold tabular">{{ number_format($counts['total']) }}</dd>
            </div>
            <div class="rounded-xl border border-rule bg-white px-4 py-3">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Last 24 hours</dt>
                <dd class="mt-1 text-2xl font-bold tabular">{{ number_format($counts['last_24h']) }}</dd>
            </div>
            <div class="rounded-xl border border-rule bg-white px-4 py-3">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Unique actors</dt>
                <dd class="mt-1 text-2xl font-bold tabular">{{ number_format($counts['actors']) }}</dd>
            </div>
            <div class="rounded-xl border border-rule bg-white px-4 py-3">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Matching filter</dt>
                <dd class="mt-1 text-2xl font-bold tabular">{{ number_format($counts['matched']) }}</dd>
            </div>
        </dl>

        {{-- Filter bar --}}
        <form method="GET" action="{{ route('admin.audit.index') }}" data-auto-submit class="grid gap-3 rounded-xl border border-rule bg-white p-3 sm:grid-cols-2 lg:grid-cols-7 lg:items-end">
            <div class="lg:col-span-2">
                <label for="audit-search" class="text-xs font-medium text-ink-soft">Search</label>
                <input id="audit-search" name="search" type="search" value="{{ $filters['search'] ?? '' }}" placeholder="Event, IP or record ID" maxlength="100" class="mt-1 w-full text-sm">
            </div>
            <div>
                <label for="event" class="text-xs font-medium text-ink-soft">Area</label>
                <select id="event" name="event" class="mt-1 w-full text-sm">
                    <option value="">All areas</option>
                    @foreach ($eventGroups as $group)
                        <option value="{{ $group }}." @selected(request('event') === $group.'.')>{{ str($group)->replace(['_', '-'], ' ')->ucfirst() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="actor_id" class="text-xs font-medium text-ink-soft">Done by</label>
                <select id="actor_id" name="actor_id" class="mt-1 w-full text-sm">
                    <option value="">Anyone</option>
                    @foreach ($users as $user)
                        <option value="{{ $user->id }}" @selected((string) request('actor_id') === (string) $user->id)>{{ $user->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="from" class="text-xs font-medium text-ink-soft">From</label>
                <input id="from" name="from" type="date" value="{{ request('from') }}" class="mt-1 w-full text-sm">
            </div>
            <div>
                <label for="to" class="text-xs font-medium text-ink-soft">To</label>
                <input id="to" name="to" type="date" value="{{ request('to') }}" class="mt-1 w-full text-sm">
            </div>
            <div>
                <label for="per_page" class="text-xs font-medium text-ink-soft">Per page</label>
                <select id="per_page" name="per_page" class="mt-1 w-full text-sm">
                    @foreach ([15, 25, 50, 100] as $size)
                        <option value="{{ $size }}" @selected($perPage === $size)>{{ $size }} rows</option>
                    @endforeach
                </select>
            </div>
            <noscript class="lg:col-span-7"><button type="submit" class="btn btn-primary">Filter</button></noscript>
        </form>

        @if ($activeFilters->isNotEmpty())
            <div class="flex flex-wrap items-center gap-2 text-sm">
                <span class="text-ink-soft">{{ number_format($logs->total()) }} matching</span>
                <a href="{{ route('admin.audit.index') }}" class="font-medium text-hazri-800 underline underline-offset-2">Clear filters</a>
            </div>
        @endif

        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $errors->first() }}</div>
        @endif

        <section class="overflow-hidden rounded-xl border border-rule bg-white">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[780px] text-left text-sm">
                    <thead class="border-b border-rule bg-slate-50 text-xs font-semibold uppercase tracking-wide text-ink-soft">
                        <tr>
                            <th scope="col" class="px-4 py-2.5">When</th>
                            <th scope="col" class="px-4 py-2.5">Who</th>
                            <th scope="col" class="px-4 py-2.5">Event</th>
                            <th scope="col" class="px-4 py-2.5">Record</th>
                            <th scope="col" class="px-4 py-2.5">Details</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-rule">
                        @forelse ($logs as $log)
                            <tr class="hover:bg-hazri-50/40">
                                <td class="whitespace-nowrap px-4 py-3 align-top text-xs text-ink-soft">
                                    <time datetime="{{ $log->created_at?->toIso8601String() }}" class="font-medium text-ink">{{ $log->created_at?->format('j M Y, H:i') }}</time>
                                </td>
                                <td class="px-4 py-3 align-top">
                                    <p class="font-medium text-ink">{{ $log->actor_id ? ($actors[$log->actor_id] ?? 'Deleted user #'.$log->actor_id) : 'System' }}</p>
                                    @if ($log->ip_address)<p class="font-mono text-[0.72rem] text-ink-soft">{{ $log->ip_address }}</p>@endif
                                </td>
                                <td class="px-4 py-3 align-top font-mono text-xs text-ink">{{ $log->event }}</td>
                                <td class="px-4 py-3 align-top text-xs text-ink-soft">{{ class_basename($log->subject_type) }} #{{ $log->subject_id }}</td>
                                <td class="px-4 py-3 align-top">
                                    @if ($log->properties)
                                        <details>
                                            <summary class="cursor-pointer text-xs font-semibold text-hazri-800 hover:underline">Show</summary>
                                            <pre class="mt-2 max-w-md overflow-x-auto whitespace-pre-wrap break-words rounded-lg border border-rule bg-slate-50 p-2 text-xs text-ink">{{ json_encode($log->properties, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
                                        </details>
                                    @else
                                        <span class="text-xs text-slate-400">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-5 py-8 text-center text-ink-soft">No audit entries match these filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-rule px-5 py-3 text-xs text-ink-soft">
                <span>
                    @if ($logs->total() > 0)
                        Showing {{ $logs->firstItem() }}–{{ $logs->lastItem() }} of {{ number_format($logs->total()) }} entries
                    @else
                        0 entries
                    @endif
                </span>
                <div>{{ $logs->links() }}</div>
            </div>
        </section>
    </div>
@endsection
