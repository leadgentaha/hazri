{{--
    Toast region. Renders the flashed `toast` payload (see App\Support\Toast)
    plus anything a page pushes onto the `toasts` stack. Success and info
    toasts dismiss themselves; warnings and errors stay until closed.
--}}
@php
    $flashed = session('toast');
    $toasts = is_array($flashed) && isset($flashed['title']) ? [$flashed] : [];
@endphp
<div data-toast-region aria-live="polite" class="pointer-events-none fixed inset-x-3 top-[4.5rem] z-50 flex flex-col items-end gap-2 sm:inset-x-auto sm:right-6 sm:w-96">
    @foreach ($toasts as $toast)
        <x-toast :tone="$toast['tone']" :title="$toast['title']" :body="$toast['body'] ?? null" :action="$toast['action'] ?? null" :items="$toast['items'] ?? []" />
    @endforeach
    @stack('toasts')
</div>
