@props(['status'])
@php
    $value = strtolower((string) $status);
    $tone = match ($value) {
        'submitted', 'pending', 'requested', 'awaiting_review' => 'waiting',
        'approved', 'reviewed', 'finalized', 'paid', 'repaid', 'issued', 'active', 'present', 'converted', 'hired' => 'done',
        'returned', 'rejected', 'cancelled', 'revoked', 'void', 'absent' => 'stopped',
        'disbursed', 'applied', 'screening', 'interview', 'offer' => 'moving',
        default => 'neutral',
    };
@endphp
<span {{ $attributes->merge(['class' => 'stamp stamp-'.$tone]) }}>{{ $slot->isEmpty() ? str_replace(['_', '-'], ' ', $value) : $slot }}</span>
