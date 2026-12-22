@extends('layouts.app')

@section('title', 'Letter templates')
@section('heading', 'HR letters')

@section('content')
    @php
        $me = auth()->user();
        $canCreate = $me->can('letters.create');
        $canIssue = $me->can('letters.issue');
        $types = \App\Models\HrLetterTemplate::TYPES;
        $starters = \App\Support\LetterPlaceholders::starters();
        $tplField = fn (string $name) => \App\Support\FieldState::attributes($errors, $name, 'template');
        $tplOld = fn (string $name, $default = '') => \App\Support\FieldState::old($errors, $name, 'template', $default);
        $tplFailed = $errors->getBag('template')->any();
        $openEditor = $canCreate && ($tplFailed || request()->boolean('new') || $editing !== null);
        $groupedPlaceholders = collect($placeholders)->groupBy('group');
        $activeFilters = collect($filters)->filter(fn ($v) => $v !== null && $v !== '');

        $initialName = $tplOld('name', $editing?->name ?? '');
        $initialType = $tplOld('letter_type', $editing?->letter_type ?? 'experience');
        $initialSigName = $tplOld('signatory_name', $editing?->signatory_name ?? '');
        $initialSigTitle = $tplOld('signatory_title', $editing?->signatory_title ?? '');
        $initialBody = $tplOld('body', $editing?->body ?? ($starters[$initialType]['body'] ?? ''));
    @endphp

    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            @include('letters.partials.tabs', ['current' => 'templates'])
            @if ($canCreate)
                <button type="button" data-template-new class="btn btn-primary">
                    <svg aria-hidden="true" class="size-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2"><path d="M8 3v10M3 8h10"/></svg>
                    New template
                </button>
            @endif
        </div>

        <form method="GET" action="{{ route('letters.templates') }}" data-auto-submit class="flex flex-wrap items-end gap-3 rounded-xl border border-rule bg-white p-3">
            <div class="min-w-56 flex-1">
                <label for="tpl-search" class="sr-only">Search templates</label>
                <input id="tpl-search" type="search" name="search" value="{{ $filters['search'] }}" placeholder="Search template name" maxlength="100" class="w-full rounded-lg border-slate-300 text-sm">
            </div>
            <div>
                <label for="tpl-type" class="sr-only">Letter type</label>
                <select id="tpl-type" name="type" class="rounded-lg border-slate-300 text-sm">
                    <option value="">All types</option>
                    @foreach ($types as $value => $type)<option value="{{ $value }}" @selected($filters['type'] === $value)>{{ $type['label'] }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="tpl-state" class="sr-only">Status</label>
                <select id="tpl-state" name="state" class="rounded-lg border-slate-300 text-sm">
                    <option value="">Active and archived</option>
                    <option value="active" @selected($filters['state'] === 'active')>Active only</option>
                    <option value="archived" @selected($filters['state'] === 'archived')>Archived only</option>
                </select>
            </div>
            <noscript><button class="btn btn-quiet">Apply</button></noscript>
        </form>

        @if ($activeFilters->isNotEmpty())
            <div class="flex flex-wrap items-center gap-2 text-sm" aria-label="Active filters">
                <span class="text-ink-soft">{{ $families->count() }} {{ $families->count() === 1 ? 'template' : 'templates' }} match</span>
                @foreach ($activeFilters as $key => $value)
                    @php
                        $chip = match ($key) {
                            'type' => $types[$value]['label'] ?? $value,
                            'state' => ucfirst($value),
                            'search' => '“'.$value.'”',
                            default => $value,
                        };
                    @endphp
                    <a href="{{ route('letters.templates', array_filter([...request()->query(), $key => null])) }}"
                        class="inline-flex items-center gap-1 rounded-full border border-rule bg-white px-2.5 py-0.5 text-ink hover:border-slate-300"
                        aria-label="Remove filter {{ $chip }}">{{ $chip }} <span aria-hidden="true" class="text-ink-soft">×</span></a>
                @endforeach
                <a href="{{ route('letters.templates') }}" class="font-medium text-hazri-800 underline underline-offset-2">Clear all</a>
            </div>
        @endif

        @if ($families->isEmpty())
            <div class="rounded-xl border border-rule bg-white px-6 py-12 text-center">
                @if ($activeFilters->isNotEmpty())
                    <p class="font-semibold">No templates match these filters.</p>
                    <a href="{{ route('letters.templates') }}" class="mt-3 inline-block text-sm font-semibold text-hazri-800 underline underline-offset-2">Clear filters</a>
                @else
                    <svg aria-hidden="true" class="mx-auto size-10 text-slate-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4"><path d="M6 3.5h7l4 4V20a.5.5 0 0 1-.5.5h-10A.5.5 0 0 1 6 20z"/><path d="M13 3.5V8h4M9 12h5M9 15.5h5"/></svg>
                    <p class="mt-3 font-semibold">No letter templates yet.</p>
                    <p class="mx-auto mt-1 max-w-md text-sm text-ink-soft">Create reusable templates for experience letters, salary certificates, and appointment letters. Saving the same name keeps a full version history.</p>
                    @if ($canCreate)
                        <button type="button" data-template-new class="btn btn-primary mt-4">Create your first template</button>
                    @endif
                @endif
            </div>
        @else
            <div class="grid gap-4 lg:grid-cols-2">
                @foreach ($families as $family)
                    @php
                        $latest = $family['latest'];
                        $versions = $family['versions'];
                        $isSalary = \App\Support\LetterPlaceholders::needsSalary($latest->body);
                    @endphp
                    <article class="flex flex-col justify-between rounded-xl border border-rule bg-white p-5">
                        <div>
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <h2 class="text-base font-bold text-ink">{{ $latest->name }}</h2>
                                    <p class="mt-0.5 text-xs text-ink-soft">
                                        {{ \App\Models\HrLetterTemplate::typeLabel($latest->letter_type) }}
                                        · v{{ $latest->version }}
                                        · {{ $family['issued'] }} {{ $family['issued'] === 1 ? 'letter' : 'letters' }} issued
                                        @if ($isSalary) · Salary fields @endif
                                    </p>
                                </div>
                                <x-stamp :status="$family['active'] ? 'active' : 'neutral'">{{ $family['active'] ? 'Active' : 'Archived' }}</x-stamp>
                            </div>

                            <p class="mt-3 line-clamp-3 whitespace-pre-line rounded-lg bg-slate-50 px-3 py-2 text-xs leading-5 text-ink-soft">{{ $latest->body }}</p>

                            @if ($latest->signatory_name || $latest->signatory_title)
                                <p class="mt-2 text-xs text-ink-soft">
                                    Signatory: <span class="font-medium text-ink">{{ $latest->signatory_name ?: '—' }}</span>{{ $latest->signatory_title ? ' · '.$latest->signatory_title : '' }}
                                </p>
                            @endif

                            @if ($versions->count() > 1)
                                <details class="mt-3 text-xs">
                                    <summary class="cursor-pointer font-medium text-hazri-800 hover:underline">Version history ({{ $versions->count() }})</summary>
                                    <ul class="mt-2 divide-y divide-rule rounded-lg border border-rule">
                                        @foreach ($versions as $ver)
                                            <li class="flex items-center justify-between gap-2 px-3 py-1.5">
                                                <span>
                                                    <span class="font-semibold text-ink">v{{ $ver->version }}</span>
                                                    <span class="text-ink-soft"> · {{ $ver->created_at?->format('j M Y') }}{{ $ver->creator ? ' by '.$ver->creator->name : '' }}</span>
                                                </span>
                                                <span class="text-ink-soft tabular">{{ $ver->issued_letters_count }} issued</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                        </div>

                        <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-rule pt-3">
                            @if ($canIssue && $family['active'])
                                <a href="{{ route('letters.index', ['issue' => 1, 'template' => $latest->id]) }}" class="btn btn-primary px-3 py-1.5 text-xs">Issue letter</a>
                            @endif
                            @if ($canCreate)
                                <button type="button" class="btn btn-quiet px-3 py-1.5 text-xs"
                                    data-template-edit
                                    data-name="{{ $latest->name }}"
                                    data-type="{{ $latest->letter_type }}"
                                    data-signatory-name="{{ $latest->signatory_name ?? '' }}"
                                    data-signatory-title="{{ $latest->signatory_title ?? '' }}"
                                    data-body="{{ $latest->body }}">
                                    New version
                                </button>
                                <form method="POST" action="{{ route('letters.templates.status', $latest) }}" class="ml-auto"
                                    @if ($family['active']) data-confirm="Archive “{{ $latest->name }}”? It will be hidden when issuing new letters, but existing issued letters remain untouched." data-confirm-title="Archive template?" data-confirm-button="Archive" @endif>
                                    @csrf
                                    <input type="hidden" name="active" value="{{ $family['active'] ? '0' : '1' }}">
                                    <button class="btn btn-quiet px-3 py-1.5 text-xs">{{ $family['active'] ? 'Archive' : 'Restore' }}</button>
                                </form>
                                <form method="POST" action="{{ route('letters.templates.destroy', $latest) }}"
                                    data-confirm="Delete “{{ $latest->name }}” and all its versions? Existing issued letters will keep their snapshots." data-confirm-title="Delete template?" data-confirm-button="Delete" data-confirm-tone="danger">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-quiet px-3 py-1.5 text-xs text-red-700 hover:bg-red-50">Delete</button>
                                </form>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </div>

    @if ($canCreate)
        <dialog id="template-editor" data-dialog @if ($openEditor) data-open-on-load @endif aria-labelledby="tpl-editor-title"
            class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-5xl border-l border-rule bg-white p-0 text-ink shadow-2xl">
            <form method="POST" action="{{ route('letters.templates.store') }}" class="flex h-full flex-col"
                data-template-form
                data-starters='@json($starters)'
                data-samples='@json(collect($placeholders)->mapWithKeys(fn ($p, $k) => [$k => $p["sample"]]))'>
                @csrf
                <header class="flex items-center justify-between border-b border-rule px-5 py-4">
                    <div>
                        <h2 id="tpl-editor-title" class="text-base font-semibold" data-tpl-heading>{{ $editing ? 'New version of '.$editing->name : 'Create letter template' }}</h2>
                        <p class="text-xs text-ink-soft">Saving with an existing template name creates a new version automatically.</p>
                    </div>
                    <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">
                        <svg aria-hidden="true" class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg>
                    </button>
                </header>

                <div class="grid min-h-0 flex-1 overflow-y-auto md:grid-cols-[minmax(0,28rem)_minmax(0,1fr)] md:overflow-hidden">
                    <div class="space-y-4 border-rule px-5 py-5 md:overflow-y-auto md:border-r">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="sm:col-span-2">
                                <label for="tpl-name" class="text-sm font-medium">Template name</label>
                                <input id="tpl-name" name="name" value="{{ $initialName }}" maxlength="255" required {!! $tplField('name') !!} class="mt-1 w-full text-sm" placeholder="e.g. Experience confirmation">
                                <x-field-error name="name" bag="template" />
                            </div>
                            <div>
                                <label for="tpl-form-type" class="text-sm font-medium">Letter type</label>
                                <select id="tpl-form-type" name="letter_type" required {!! $tplField('letter_type') !!} class="mt-1 w-full text-sm">
                                    @foreach ($types as $value => $type)
                                        <option value="{{ $value }}" @selected($initialType === $value)>{{ $type['label'] }}</option>
                                    @endforeach
                                </select>
                                <x-field-error name="letter_type" bag="template" />
                            </div>
                            <div class="flex items-end">
                                <button type="button" data-load-starter class="btn btn-quiet w-full justify-center text-xs">Insert starter wording</button>
                            </div>
                            <div>
                                <label for="tpl-sig-name" class="text-sm font-medium">Authorized signatory</label>
                                <input id="tpl-sig-name" name="signatory_name" value="{{ $initialSigName }}" maxlength="255" {!! $tplField('signatory_name') !!} class="mt-1 w-full text-sm" placeholder="e.g. Taha Faisal">
                                <x-field-error name="signatory_name" bag="template" />
                            </div>
                            <div>
                                <label for="tpl-sig-title" class="text-sm font-medium">Signatory title</label>
                                <input id="tpl-sig-title" name="signatory_title" value="{{ $initialSigTitle }}" maxlength="255" {!! $tplField('signatory_title') !!} class="mt-1 w-full text-sm" placeholder="e.g. HR Manager">
                                <x-field-error name="signatory_title" bag="template" />
                            </div>
                        </div>

                        <div>
                            <div class="flex items-baseline justify-between">
                                <label for="tpl-body" class="text-sm font-medium">Template body</label>
                                <span class="text-xs text-ink-soft">Click a field below to insert</span>
                            </div>
                            <textarea id="tpl-body" name="body" rows="10" maxlength="30000" required {!! $tplField('body') !!} class="mt-1 w-full font-sans text-sm leading-6">{{ $initialBody }}</textarea>
                            <x-field-error name="body" bag="template" />
                        </div>

                        <div class="space-y-2 rounded-lg border border-rule bg-slate-50 p-3">
                            <p class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Available placeholders</p>
                            @foreach ($groupedPlaceholders as $group => $items)
                                <div>
                                    <p class="text-[0.7rem] font-semibold text-ink-soft">{{ $group }}</p>
                                    <div class="mt-1 flex flex-wrap gap-1.5">
                                        @foreach ($items as $key => $meta)
                                            @php($token = '{'.'{'.$key.'}'.'}')
                                            <button type="button" data-insert-placeholder="{{ $token }}"
                                                class="rounded border border-rule bg-white px-2 py-0.5 font-mono text-[0.72rem] text-ink hover:border-hazri-600 hover:bg-hazri-50"
                                                title="{{ $meta['label'] }} (e.g. {{ $meta['sample'] }})">
                                                {{ $token }}
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    {{-- Live sample preview --}}
                    <section class="flex min-h-0 flex-col bg-paper max-md:border-t max-md:border-rule" aria-labelledby="tpl-preview-title">
                        <div class="flex items-center justify-between px-5 pb-2 pt-4">
                            <h3 id="tpl-preview-title" class="text-sm font-semibold">Sample preview</h3>
                            <span class="text-xs text-ink-soft">Uses sample employee data</span>
                        </div>
                        <div class="min-h-0 flex-1 px-5 pb-5 md:overflow-y-auto">
                            <article class="mx-auto min-h-[28rem] max-w-[42rem] rounded-sm border border-rule bg-white px-6 py-8 text-[0.875rem] leading-6 text-ink sm:px-12">
                                <div class="flex items-start justify-between gap-4 border-b border-rule pb-3">
                                    <p class="text-base font-bold">{{ config('app.name') }}</p>
                                    <p class="text-right text-xs text-ink-soft">
                                        <span class="block font-mono">EXP-{{ now()->year }}-0001</span>
                                        <span>{{ now()->format('j F Y') }}</span>
                                    </p>
                                </div>
                                <h4 class="mt-5 text-center text-sm font-bold uppercase tracking-wide" data-tpl-pv="name">{{ $initialName ?: 'Template title' }}</h4>
                                <div class="mt-4 whitespace-pre-wrap break-words" data-tpl-pv="body"></div>
                                <div class="mt-10">
                                    <div class="w-48 border-t border-ink-soft pt-1 text-xs text-ink-soft">Authorized signature</div>
                                    <p class="mt-1 text-sm font-semibold" data-tpl-pv="signatory_name"></p>
                                    <p class="text-xs text-ink-soft" data-tpl-pv="signatory_title"></p>
                                </div>
                            </article>
                        </div>
                    </section>
                </div>

                <footer class="flex flex-wrap items-center justify-end gap-2 border-t border-rule px-5 py-4">
                    <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                    <button class="btn btn-primary">Save template version</button>
                </footer>
            </form>
        </dialog>
    @endif
@endsection
