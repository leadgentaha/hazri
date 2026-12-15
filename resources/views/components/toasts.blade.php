{{--
    Toast region. Renders the flashed `toast` payload (see App\Support\Toast)
    plus anything a page pushes onto the `toasts` stack. Success and info
    toasts dismiss themselves; warnings and errors stay until closed.
--}}
@php
    $flashed = session('toast');
    $toasts = is_array($flashed) && isset($flashed['title']) ? [$flashed] : [];
@endphp
{{-- A manual popover so toasts can sit above open dialogs (both live in the top layer). --}}
<div data-toast-region popover="manual" aria-live="polite"
    class="pointer-events-none fixed bottom-auto left-3 right-auto top-[4.5rem] z-50 m-0 flex h-auto w-[calc(100%-1.5rem)] flex-col items-end gap-2 overflow-visible border-0 bg-transparent p-0 sm:left-auto sm:right-6 sm:w-96">
    @foreach ($toasts as $toast)
        <x-toast :tone="$toast['tone']" :title="$toast['title']" :body="$toast['body'] ?? null" :action="$toast['action'] ?? null" :items="$toast['items'] ?? []" />
    @endforeach
    @stack('toasts')
</div>
