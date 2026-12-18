@php
    $items = ['all' => ['label' => 'Overview', 'count' => null]];
    if ($canViewCandidates) {
        $items['candidates'] = ['label' => 'Candidates', 'count' => $candidateStats['total']];
    }
    if ($canViewBudgets) {
        $items['budgets'] = ['label' => 'Hiring budgets', 'count' => $budgetStats['total']];
    }
@endphp
@if (count($items) > 2)
    <nav aria-label="Hiring sections" class="flex gap-1 border-b border-rule">
        @foreach ($items as $key => $item)
            <a href="{{ route('hiring.index', $key === 'all' ? [] : ['tab' => $key]) }}"
                @if ($tab === $key) aria-current="page" @endif
                class="-mb-px inline-flex items-center gap-2 border-b-2 px-3 pb-2.5 pt-1 text-sm font-semibold {{ $tab === $key ? 'border-hazri-700 text-ink' : 'border-transparent text-ink-soft hover:text-ink' }}">
                {{ $item['label'] }}
                @if ($item['count'] !== null)
                    <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium tabular text-ink-soft">{{ number_format($item['count']) }}</span>
                @endif
            </a>
        @endforeach
    </nav>
@endif
