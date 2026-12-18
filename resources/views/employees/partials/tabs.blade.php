<nav aria-label="Employee sections" class="flex gap-1 border-b border-rule">
    <a href="{{ route('employees.index') }}" @if ($current === 'index') aria-current="page" @endif
        class="-mb-px border-b-2 px-3 pb-2.5 pt-1 text-sm font-semibold {{ $current === 'index' ? 'border-hazri-700 text-ink' : 'border-transparent text-ink-soft hover:text-ink' }}">
        Directory
    </a>
    @can('employees.import')
        <a href="{{ route('employees.imports.create') }}" @if ($current === 'import') aria-current="page" @endif
            class="-mb-px border-b-2 px-3 pb-2.5 pt-1 text-sm font-semibold {{ $current === 'import' ? 'border-hazri-700 text-ink' : 'border-transparent text-ink-soft hover:text-ink' }}">
            Import CSV
        </a>
    @endcan
</nav>
