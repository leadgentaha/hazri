@extends('layouts.app')

@section('title', 'Audit log')
@section('heading', 'Audit log')

@section('content')
    <section class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-7">
        <div>
            <h2 class="text-lg font-semibold">Recorded changes</h2>
            <p class="mt-1 text-sm text-slate-600">Every create, change, approval and download recorded by Hazri, newest first. Entries cannot be edited or deleted.</p>
        </div>

        <form method="GET" action="{{ route('admin.audit.index') }}" class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-5 lg:items-end">
            <div>
                <label for="event" class="block text-xs font-medium text-slate-600">Area</label>
                <select id="event" name="event" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                    <option value="">All areas</option>
                    @foreach ($eventGroups as $group)
                        <option value="{{ $group }}." @selected(request('event') === $group.'.')>{{ str($group)->replace(['_', '-'], ' ')->ucfirst() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="actor_id" class="block text-xs font-medium text-slate-600">Done by</label>
                <select id="actor_id" name="actor_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                    <option value="">Anyone</option>
                    @foreach ($users as $user)
                        <option value="{{ $user->id }}" @selected((string) request('actor_id') === (string) $user->id)>{{ $user->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="from" class="block text-xs font-medium text-slate-600">From</label>
                <input id="from" name="from" type="date" value="{{ request('from') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label for="to" class="block text-xs font-medium text-slate-600">To</label>
                <input id="to" name="to" type="date" value="{{ request('to') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div class="flex gap-2">
                <button type="submit" class="flex-1 rounded-lg bg-hazri-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-hazri-800">Filter</button>
                <a href="{{ route('admin.audit.index') }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50">Clear</a>
            </div>
        </form>

        @if ($errors->any())
            <div role="alert" class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $errors->first() }}</div>
        @endif

        <div class="mt-5 overflow-x-auto">
            <table class="w-full min-w-[820px] text-left text-sm">
                <thead class="border-b border-slate-200 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th scope="col" class="px-3 py-3 font-medium">When</th>
                        <th scope="col" class="px-3 py-3 font-medium">Who</th>
                        <th scope="col" class="px-3 py-3 font-medium">What</th>
                        <th scope="col" class="px-3 py-3 font-medium">Record</th>
                        <th scope="col" class="px-3 py-3 font-medium">Details</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($logs as $log)
                        <tr>
                            <td class="whitespace-nowrap px-3 py-3 align-top text-slate-600">
                                <time datetime="{{ $log->created_at?->toIso8601String() }}">{{ $log->created_at?->format('j M Y, H:i') }}</time>
                            </td>
                            <td class="px-3 py-3 align-top">
                                <p class="font-medium text-slate-900">{{ $log->actor_id ? ($actors[$log->actor_id] ?? 'Deleted user #'.$log->actor_id) : 'System' }}</p>
                                @if ($log->ip_address)<p class="text-xs text-slate-500">{{ $log->ip_address }}</p>@endif
                            </td>
                            <td class="px-3 py-3 align-top font-mono text-xs text-slate-800">{{ $log->event }}</td>
                            <td class="px-3 py-3 align-top text-slate-600">{{ class_basename($log->subject_type) }} #{{ $log->subject_id }}</td>
                            <td class="px-3 py-3 align-top">
                                @if ($log->properties)
                                    <details>
                                        <summary class="cursor-pointer text-xs font-medium text-hazri-700">Show</summary>
                                        <pre class="mt-2 max-w-md overflow-x-auto whitespace-pre-wrap break-words rounded-lg bg-slate-50 p-2 text-xs text-slate-700">{{ json_encode($log->properties, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
                                    </details>
                                @else
                                    <span class="text-xs text-slate-400">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-3 py-8 text-center text-slate-500">No entries match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-5">{{ $logs->links() }}</div>
    </section>
@endsection
