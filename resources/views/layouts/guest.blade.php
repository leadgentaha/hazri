<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="theme-color" content="#14306b">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <title>@yield('title', 'Sign in') · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
@php
    // A fixed week of glazed tiles: the attendance mosaic the app is built on.
    $mosaic = 'ppplpvpappppplpppvpppappplppppppvplppppapppppplppppvpppppplpappppppvpppplpppppapppvpppppppplpppp';
    $tileClass = ['p' => 'tile-present', 'l' => 'tile-late', 'v' => 'tile-leave', 'a' => 'tile-absent'];
@endphp
<body class="min-h-screen bg-paper text-ink antialiased">
    <div class="grid min-h-screen lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]">
        <aside class="relative flex flex-col justify-between overflow-hidden bg-hazri-800 px-6 py-6 text-white sm:px-10 lg:py-10">
            <div class="flex items-center gap-3">
                <span class="grid size-9 grid-cols-2 gap-[3px]" aria-hidden="true">
                    <span class="tile tile-present"></span><span class="tile tile-late"></span>
                    <span class="tile bg-white"></span><span class="tile tile-leave"></span>
                </span>
                <span class="leading-tight">
                    <span class="block text-lg font-bold tracking-tight">Hazri</span>
                    <span lang="ur" class="block text-xs text-[#9fb1d6]">حاضری</span>
                </span>
            </div>

            <div class="my-10 hidden lg:block" aria-hidden="true">
                <div class="grid max-w-md grid-cols-12 gap-1.5">
                    @foreach (str_split($mosaic) as $cell)
                        <span class="tile {{ $tileClass[$cell] }}"></span>
                    @endforeach
                </div>
            </div>

            <div class="hidden max-w-md lg:block">
                <p class="text-2xl font-bold leading-tight tracking-tight">Attendance, leave and payroll for every branch, in one register.</p>
                <ul class="mt-5 flex flex-wrap gap-x-5 gap-y-2 text-sm text-[#dbe3f4]">
                    <li class="flex items-center gap-2"><span class="tile tile-present size-3"></span>Present</li>
                    <li class="flex items-center gap-2"><span class="tile tile-late size-3"></span>Late</li>
                    <li class="flex items-center gap-2"><span class="tile tile-leave size-3"></span>On leave</li>
                    <li class="flex items-center gap-2"><span class="tile tile-absent size-3"></span>Absent</li>
                </ul>
            </div>
            <div class="rail-lattice pointer-events-none absolute inset-x-0 bottom-0 h-72" aria-hidden="true"></div>
        </aside>

        <main class="flex items-center justify-center px-4 py-10 sm:px-8">
            <div class="w-full max-w-sm">
                @yield('content')
            </div>
        </main>
    </div>
</body>
</html>
