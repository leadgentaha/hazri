<?php

namespace App\Support;

/**
 * Builds the flash payload the layout renders as a toast.
 *
 * Usage: return back()->with('toast', Toast::success('Period created', 'Add employees to continue.'));
 *
 * A toast has a short title, an optional one-line body, an optional action
 * link and an optional list of items (for batch results such as "2 need
 * attention"), each with a label, a reason and an optional link.
 */
final class Toast
{
    public const TONES = ['success', 'info', 'warning', 'error'];

    /**
     * @param  array{label: string, url: string}|null  $action
     * @param  list<array{label: string, text?: string, url?: string}>  $items
     * @return array<string, mixed>
     */
    public static function make(string $tone, string $title, ?string $body = null, ?array $action = null, array $items = []): array
    {
        return [
            'tone' => in_array($tone, self::TONES, true) ? $tone : 'info',
            'title' => $title,
            'body' => $body,
            'action' => $action,
            'items' => array_values($items),
        ];
    }

    /** @param  array{label: string, url: string}|null  $action */
    public static function success(string $title, ?string $body = null, ?array $action = null): array
    {
        return self::make('success', $title, $body, $action);
    }

    /** @param  array{label: string, url: string}|null  $action */
    public static function info(string $title, ?string $body = null, ?array $action = null): array
    {
        return self::make('info', $title, $body, $action);
    }

    /**
     * @param  list<array{label: string, text?: string, url?: string}>  $items
     */
    public static function warning(string $title, ?string $body = null, array $items = []): array
    {
        return self::make('warning', $title, $body, null, $items);
    }

    /**
     * @param  list<array{label: string, text?: string, url?: string}>  $items
     */
    public static function error(string $title, ?string $body = null, array $items = []): array
    {
        return self::make('error', $title, $body, null, $items);
    }
}
