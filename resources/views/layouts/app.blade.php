<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <title>@yield('title', 'Dashboard') · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
@php
    $authUser = auth()->user();
    $icons = [
        'dashboard' => '<rect x="3.5" y="3.5" width="7" height="8" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="5" rx="1.5"/><rect x="13.5" y="11.5" width="7" height="9" rx="1.5"/><rect x="3.5" y="14.5" width="7" height="6" rx="1.5"/>',
        'employees' => '<circle cx="9" cy="8" r="3.5"/><path d="M3 20v-1a6 6 0 0 1 12 0v1M16.5 4.7a3.5 3.5 0 0 1 0 6.6M18.5 14.4A5.5 5.5 0 0 1 21 19v1"/>',
        'hiring' => '<circle cx="10" cy="8" r="3.5"/><path d="M4 20v-1a6 6 0 0 1 9-5.2M18 14v6M15 17h6"/>',
        'letters' => '<path d="M7 3.5h7l4 4V20a.5.5 0 0 1-.5.5h-10A.5.5 0 0 1 7 20z" transform="translate(-1 0)"/><path d="M13 3.5V8h4M9 12h6M9 15.5h6"/>',
        'attendance' => '<rect x="3.5" y="5" width="17" height="15.5" rx="2"/><path d="M3.5 9.5h17M8 3v4M16 3v4M8.5 15l2.2 2.2L15.5 13"/>',
        'shifts' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
        'leave' => '<path d="M4 20.5h16M6 20.5V11l6-4.5 6 4.5v9.5"/><path d="M10 20.5v-5h4v5"/>',
        'payroll' => '<rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18M7 15h3"/>',
        'organization' => '<path d="M3 21h18M5 21V7l7-4 7 4v14M9 10h.01M15 10h.01M9 14h.01M15 14h.01M10 21v-4h4v4"/>',
        'approvals' => '<path d="M4 13.5l3.5-8h9l3.5 8V19a1.5 1.5 0 0 1-1.5 1.5h-13A1.5 1.5 0 0 1 4 19z"/><path d="M4 13.5h4.5l1 2h5l1-2H20"/>',
        'system' => '<rect x="3.5" y="4.5" width="17" height="12" rx="1.5"/><path d="M8.5 20.5h7M12 16.5v4M7 11l2.5-2.5 2.5 2.5 4-4"/>',
        'audit' => '<path d="M12 3.5l7 3v5.5c0 4.2-3 7.4-7 8.5-4-1.1-7-4.3-7-8.5V6.5z"/><path d="M9 12l2 2 4-4"/>',
        'users' => '<circle cx="12" cy="8" r="3.5"/><path d="M5 20v-1a7 7 0 0 1 14 0v1"/><path d="M17.5 3.5l1 1.2 1.5.3-1 1.2.2 1.5-1.7-.6-1.7.6.2-1.5-1-1.2 1.5-.3z"/>',
    ];
    $pendingCount = $authUser->canAny(['attendance.review', 'attendance.submit', 'leaves.approve', 'advances.approve', 'payroll.review', 'payroll.approve', 'payroll.finalize', 'payroll.mark-paid', 'hiring-budget.approve'])
        ? app(\App\Support\PendingWork::class)->count($authUser)
        : 0;
    // Each area of the app owns one tile hue.
    $groupHues = ['Time' => 'bg-tile-present', 'People' => 'bg-tile-late', 'Money' => 'bg-tile-leave', 'Settings' => 'bg-hazri-200'];
    $groups = [
        '' => [
            ['label' => 'Dashboard', 'route' => 'dashboard', 'match' => 'dashboard', 'icon' => 'dashboard', 'show' => true],
            ['label' => 'Approvals', 'route' => 'approvals.index', 'match' => 'approvals.*', 'icon' => 'approvals', 'show' => $authUser->canAny(['attendance.review', 'attendance.submit', 'leaves.approve', 'advances.approve', 'payroll.review', 'payroll.approve', 'payroll.finalize', 'payroll.mark-paid', 'hiring-budget.approve'])],
        ],
        'Time' => [
            ['label' => 'Attendance', 'route' => 'attendance.index', 'match' => 'attendance.*', 'icon' => 'attendance', 'show' => $authUser->can('attendance.view')],
            ['label' => 'Leave & advances', 'route' => 'people-operations.index', 'match' => 'people-operations.*', 'icon' => 'leave', 'show' => $authUser->can('leaves.view') || $authUser->can('advances.view')],
            ['label' => 'Shifts', 'route' => 'shifts.index', 'match' => 'shifts.*', 'icon' => 'shifts', 'show' => $authUser->can('shifts.view')],
        ],
        'People' => [
            ['label' => 'Employees', 'route' => 'employees.index', 'match' => 'employees.*', 'icon' => 'employees', 'show' => $authUser->can('employees.view')],
            ['label' => 'Hiring', 'route' => 'hiring.index', 'match' => 'hiring.*', 'icon' => 'hiring', 'show' => $authUser->can('hiring.view') || $authUser->can('hiring-budget.view')],
            ['label' => 'HR letters', 'route' => 'letters.index', 'match' => 'letters.*', 'icon' => 'letters', 'show' => $authUser->can('letters.view')],
        ],
        'Money' => [
            ['label' => 'Payroll', 'route' => 'payroll.index', 'match' => 'payroll.*', 'icon' => 'payroll', 'show' => $authUser->can('payroll.view')],
        ],
        'Settings' => [
            ['label' => 'Organization', 'route' => 'organization.index', 'match' => 'organization.*', 'icon' => 'organization', 'show' => $authUser->can('organization.manage')],
            ['label' => 'User management', 'route' => 'admin.users.index', 'match' => 'admin.users.*', 'icon' => 'users', 'show' => $authUser->can('users.view')],
            ['label' => 'Audit log', 'route' => 'admin.audit.index', 'match' => 'admin.audit.*', 'icon' => 'audit', 'show' => $authUser->can('audit.view')],
            ['label' => 'System status', 'route' => 'admin.system.index', 'match' => 'admin.system.*', 'icon' => 'system', 'show' => $authUser->can('settings.manage')],
        ],
    ];
    $initials = collect(preg_split('/\s+/', trim($authUser->name)))->filter()->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->join('');
    $roles = $authUser->getRoleNames()->map(fn ($role) => str($role)->replace('-', ' ')->ucfirst())->join(', ');
@endphp
<body class="min-h-screen bg-paper text-ink antialiased">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-3 focus:text-hazri-800 focus:shadow-lg">
        Skip to main content
    </a>

    <div data-sidebar-backdrop class="fixed inset-0 z-30 hidden bg-ink/40 lg:hidden"></div>

    <aside data-sidebar id="main-sidebar" class="fixed inset-y-0 left-0 z-40 flex w-64 flex-col overflow-hidden bg-hazri-800 text-white lg:z-20">
        <div class="rail-lattice pointer-events-none absolute inset-x-0 bottom-0 h-72" aria-hidden="true"></div>
        <div class="flex h-16 items-center justify-between px-5">
            <a href="{{ route('dashboard') }}" class="flex items-center gap-3 rounded-lg">
                <span class="grid size-9 grid-cols-2 gap-[3px]" aria-hidden="true">
                    <span class="tile tile-present"></span><span class="tile tile-late"></span>
                    <span class="tile bg-white"></span><span class="tile tile-leave"></span>
                </span>
                <span class="leading-tight">
                    <span class="block text-lg font-bold tracking-tight">Hazri</span>
                    <span lang="ur" class="block text-xs text-[#9fb1d6]">حاضری</span>
                </span>
            </a>
            <button type="button" data-sidebar-close class="rounded-lg p-2 text-[#dbe3f4] hover:bg-white/10 lg:hidden" aria-label="Close menu">
                <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
        </div>

        <nav aria-label="Main navigation" class="relative flex-1 overflow-y-auto px-3 pb-4">
            @foreach ($groups as $group => $items)
                @php($visible = array_filter($items, fn ($item) => $item['show']))
                @continue($visible === [])
                <div class="{{ $group ? 'mt-5' : 'mt-1' }}">
                    @if ($group)
                        <p class="flex items-center gap-2 px-3 pb-1.5 text-xs font-semibold text-[#9fb1d6]"><span class="size-2 rounded-[2px] {{ $groupHues[$group] ?? 'bg-white/40' }}" aria-hidden="true"></span>{{ $group }}</p>
                    @endif
                    <ul class="space-y-0.5">
                        @foreach ($visible as $item)
                            <li>
                                <a href="{{ route($item['route']) }}" class="nav-link" @if (request()->routeIs($item['match'])) aria-current="page" @endif>
                                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">{!! $icons[$item['icon']] !!}</svg>
                                    {{ $item['label'] }}
                                    @if ($item['route'] === 'approvals.index' && $pendingCount > 0)
                                        <span class="nav-count" aria-label="{{ $pendingCount }} waiting">{{ $pendingCount }}</span>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </nav>

        <div class="relative border-t border-white/10 p-4">
            <div class="flex items-center gap-3">
                <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-white/10 text-sm font-semibold" aria-hidden="true">{{ $initials }}</span>
                <div class="min-w-0">
                    <p class="truncate text-sm font-medium">{{ $authUser->name }}</p>
                    <p class="truncate text-xs text-[#9fb1d6]">{{ $roles }}</p>
                    <a href="{{ route('account.show') }}" class="text-xs font-medium text-[#dbe3f4] underline-offset-2 hover:underline" @if (request()->routeIs('account.*')) aria-current="page" @endif>My account</a>
                </div>
            </div>
            <form method="POST" action="{{ route('logout') }}" class="mt-3">
                @csrf
                <button type="submit" class="w-full rounded-lg border border-white/15 px-3 py-2 text-sm font-medium text-[#e8edf8] transition hover:bg-white/10">
                    Sign out
                </button>
            </form>
        </div>
    </aside>

    <div class="min-w-0 lg:pl-64">
        <header class="sticky top-0 z-10 flex min-h-16 items-center gap-3 border-b border-rule bg-white/95 px-4 backdrop-blur sm:px-8">
            <button type="button" data-sidebar-open aria-controls="main-sidebar" aria-expanded="false" class="-ml-1 rounded-lg p-2 text-ink hover:bg-paper lg:hidden" aria-label="Open menu">
                <svg aria-hidden="true" class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
            </button>
            <h1 class="min-w-0 flex-1 truncate text-lg font-semibold tracking-tight">@yield('heading', 'Dashboard')</h1>
            <p class="hidden text-sm text-ink-soft sm:block"><time datetime="{{ now()->toDateString() }}">{{ now()->format('l, j F Y') }}</time></p>
        </header>

        <main id="main-content" tabindex="-1" class="mx-auto w-full max-w-7xl overflow-x-hidden px-4 py-5 sm:px-8 sm:py-8">
            @yield('content')
        </main>
    </div>
    <x-toasts />
    <x-confirm-dialog />
    @stack('scripts')
</body>
</html>
