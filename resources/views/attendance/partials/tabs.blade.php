<nav aria-label="Attendance sections" class="flex gap-1 border-b border-rule">
    @foreach (['index' => 'Daily register', 'reports.monthly' => 'Analytics & reports', 'devices.index' => 'ZKTeco devices'] as $route => $label)
        <a href="{{ route('attendance.'.$route) }}" @if ($current === $route) aria-current="page" @endif
            class="-mb-px border-b-2 px-3 pb-2.5 pt-1 text-sm font-semibold {{ $current === $route ? 'border-hazri-700 text-ink' : 'border-transparent text-ink-soft hover:text-ink' }}">{{ $label }}</a>
    @endforeach
</nav>
