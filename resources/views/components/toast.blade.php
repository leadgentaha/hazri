@props(['tone' => 'info', 'title', 'body' => null, 'action' => null, 'items' => []])
@php
    $urgent = in_array($tone, ['warning', 'error'], true);
    $label = ['success' => 'Done', 'info' => 'Note', 'warning' => 'Needs attention', 'error' => 'Not saved'][$tone] ?? 'Note';
@endphp
<div data-toast data-tone="{{ $tone }}" @unless ($urgent) data-autohide @endunless
    role="{{ $urgent ? 'alert' : 'status' }}"
    class="toast toast-{{ $tone }} pointer-events-auto w-full">
    <span class="toast-tile" aria-hidden="true"></span>
    <div class="min-w-0 flex-1">
        <p class="text-sm font-semibold text-ink"><span class="sr-only">{{ $label }}: </span>{{ $title }}</p>
        @if ($body)
            <p class="mt-0.5 text-sm text-ink-soft">{{ $body }}</p>
        @endif
        @if ($items !== [])
            <ul class="mt-2 max-h-48 space-y-1 overflow-y-auto text-sm">
                @foreach ($items as $item)
                    <li class="flex gap-2">
                        @if (! empty($item['url']))
                            <a href="{{ $item['url'] }}" class="shrink-0 font-medium text-hazri-800 underline underline-offset-2">{{ $item['label'] }}</a>
                        @else
                            <span class="shrink-0 font-medium text-ink">{{ $item['label'] }}</span>
                        @endif
                        @if (! empty($item['text']))<span class="min-w-0 text-ink-soft">{{ $item['text'] }}</span>@endif
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($action)
            <a href="{{ $action['url'] }}" class="mt-2 inline-block text-sm font-semibold text-hazri-800 underline underline-offset-2">{{ $action['label'] }}</a>
        @endif
    </div>
    <button type="button" data-toast-close class="-m-1 shrink-0 rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Dismiss">
        <svg aria-hidden="true" class="size-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 4l8 8M12 4l-8 8"/></svg>
    </button>
</div>
