<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>@yield('title', 'Dashboard') · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-3 focus:text-teal-900 focus:shadow-lg">
        Skip to main content
    </a>
    <div class="min-h-screen md:flex">
        <aside class="flex w-full flex-col border-b border-slate-200 bg-white md:min-h-screen md:w-64 md:border-b-0 md:border-r">
            <a href="{{ route('dashboard') }}" class="flex h-16 items-center gap-3 border-b border-slate-100 px-6">
                <span class="flex size-9 items-center justify-center rounded-xl bg-teal-700 text-sm font-bold text-white">H</span>
                <span class="text-lg font-semibold tracking-tight">Hazri</span>
            </a>
            <nav aria-label="Main navigation" class="p-4">
                <a href="{{ route('dashboard') }}" @if (request()->routeIs('dashboard')) aria-current="page" @endif
                    class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition {{ request()->routeIs('dashboard') ? 'bg-teal-50 text-teal-800' : 'text-slate-700 hover:bg-slate-50 hover:text-slate-950' }}">
                    <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                        <rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/>
                    </svg>
                    Dashboard
                </a>
                @can('users.view')
                    <a href="{{ route('admin.users.index') }}" @if (request()->routeIs('admin.users.*')) aria-current="page" @endif
                        class="mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition {{ request()->routeIs('admin.users.*') ? 'bg-teal-50 text-teal-800' : 'text-slate-700 hover:bg-slate-50 hover:text-slate-950' }}">
                        <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                            <circle cx="9" cy="8" r="3.5"/><path d="M3 20v-1.5a6 6 0 0 1 12 0V20M16 5.2a3.5 3.5 0 0 1 0 6.6M18 14a5 5 0 0 1 3 4.5V20"/>
                        </svg>
                        User management
                    </a>
                @endcan
                @can('employees.view')
                    <a href="{{ route('employees.index') }}" @if (request()->routeIs('employees.*')) aria-current="page" @endif
                        class="mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition {{ request()->routeIs('employees.*') ? 'bg-teal-50 text-teal-800' : 'text-slate-700 hover:bg-slate-50 hover:text-slate-950' }}">
                        <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                            <circle cx="9" cy="8" r="3.5"/><path d="M3 20v-1.5a6 6 0 0 1 12 0V20M18 8v6M15 11h6"/>
                        </svg>
                        Employees
                    </a>
                @endcan
                @can('attendance.view')
                    <a href="{{ route('attendance.index') }}" @if (request()->routeIs('attendance.*')) aria-current="page" @endif
                        class="mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition {{ request()->routeIs('attendance.*') ? 'bg-teal-50 text-teal-800' : 'text-slate-700 hover:bg-slate-50 hover:text-slate-950' }}">
                        Attendance
                    </a>
                @endcan
                @can('shifts.view')
                    <a href="{{ route('shifts.index') }}" @if (request()->routeIs('shifts.*')) aria-current="page" @endif
                        class="mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition {{ request()->routeIs('shifts.*') ? 'bg-teal-50 text-teal-800' : 'text-slate-700 hover:bg-slate-50 hover:text-slate-950' }}">
                        Shifts
                    </a>
                @endcan
                @if (auth()->user()->can('leaves.view') || auth()->user()->can('advances.view'))
                    <a href="{{ route('people-operations.index') }}" @if (request()->routeIs('people-operations.*')) aria-current="page" @endif
                        class="mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition {{ request()->routeIs('people-operations.*') ? 'bg-teal-50 text-teal-800' : 'text-slate-700 hover:bg-slate-50 hover:text-slate-950' }}">
                        Leave &amp; advances
                    </a>
                @endif
                @if (auth()->user()->can('hiring.view') || auth()->user()->can('hiring-budget.view'))
                    <a href="{{ route('hiring.index') }}" @if (request()->routeIs('hiring.*')) aria-current="page" @endif
                        class="mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition {{ request()->routeIs('hiring.*') ? 'bg-teal-50 text-teal-800' : 'text-slate-700 hover:bg-slate-50 hover:text-slate-950' }}">
                        Hiring
                    </a>
                @endif
                @can('letters.view')
                    <a href="{{ route('letters.index') }}" @if (request()->routeIs('letters.*')) aria-current="page" @endif
                        class="mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition {{ request()->routeIs('letters.*') ? 'bg-teal-50 text-teal-800' : 'text-slate-700 hover:bg-slate-50 hover:text-slate-950' }}">
                        HR letters
                    </a>
                @endcan
                @can('payroll.view')
                    <a href="{{ route('payroll.index') }}" @if (request()->routeIs('payroll.*')) aria-current="page" @endif
                        class="mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition {{ request()->routeIs('payroll.*') ? 'bg-teal-50 text-teal-800' : 'text-slate-700 hover:bg-slate-50 hover:text-slate-950' }}">
                        Payroll
                    </a>
                @endcan
                @can('organization.manage')
                    <a href="{{ route('organization.index') }}" @if (request()->routeIs('organization.*')) aria-current="page" @endif
                        class="mt-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition {{ request()->routeIs('organization.*') ? 'bg-teal-50 text-teal-800' : 'text-slate-700 hover:bg-slate-50 hover:text-slate-950' }}">
                        <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                            <path d="M3 21h18M5 21V7l7-4 7 4v14M9 10h.01M15 10h.01M9 14h.01M15 14h.01M10 21v-4h4v4"/>
                        </svg>
                        Organization
                    </a>
                @endcan
            </nav>
            <div class="mt-auto hidden border-t border-slate-100 p-5 text-xs leading-5 text-slate-500 md:block">
                Attendance is manually entered; no missing attendance is inferred.
            </div>
        </aside>

        <div class="min-w-0 flex-1">
            <header class="flex min-h-16 items-center justify-between gap-4 border-b border-slate-200 bg-white px-5 sm:px-8">
                <div>
                    <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Hazri HRMS</p>
                    <h1 class="text-lg font-semibold">@yield('heading', 'Dashboard')</h1>
                </div>
                <div class="flex items-center gap-3">
                    <div class="hidden text-right sm:block">
                        <p class="text-sm font-medium">{{ auth()->user()->name }}</p>
                        <p class="text-xs text-slate-500">{{ auth()->user()->getRoleNames()->map(fn ($role) => str($role)->replace('-', ' ')->title())->join(', ') }}</p>
                    </div>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-teal-600 focus:ring-offset-2">
                            Sign out
                        </button>
                    </form>
                </div>
            </header>

            <main id="main-content" tabindex="-1" class="mx-auto w-full max-w-7xl p-5 sm:p-8">
                @yield('content')
            </main>
        </div>
    </div>
    @stack('scripts')
</body>
</html>
