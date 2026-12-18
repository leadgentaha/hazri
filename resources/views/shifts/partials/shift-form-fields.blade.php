@php
    $showErrors = old('_drawer') === $drawerId;
    $attr = fn (string $name) => $showErrors ? \App\Support\FieldState::attributes($errors, $name) : '';
    $val = function (string $name, mixed $default = null) use ($showErrors) {
        return $showErrors ? old($name, $default) : $default;
    };

    $defaultBranchId = $shift?->branch_id ?? $branches->first()?->id;
    $selectedBranchId = (int) $val('branch_id', $defaultBranchId);
    $selectedDeptId = $val('department_id', $shift?->department_id);
    $defaultCode = $isDuplicate && $shift ? $shift->code.'_COPY' : $shift?->code;
    $defaultName = $isDuplicate && $shift ? $shift->name.' (Copy)' : $shift?->name;
    $defaultStarts = $shift ? substr((string) $shift->starts_at, 0, 5) : '09:00';
    $defaultEnds = $shift ? substr((string) $shift->ends_at, 0, 5) : '18:00';
    $defaultNextDay = (bool) $val('ends_next_day', $shift?->ends_next_day ?? false);
    $defaultWeekdays = array_map('intval', (array) $val('scheduled_weekdays', $shift?->scheduled_weekdays ?? []));
@endphp

<input type="hidden" name="_drawer" value="{{ $drawerId }}">

<div class="space-y-4">
    <div class="rounded-lg border border-rule bg-slate-50 px-3.5 py-2.5">
        <p class="text-[11px] font-semibold uppercase tracking-wide text-ink-soft">Schedule summary</p>
        <p data-shift-summary class="mt-0.5 text-sm font-medium text-ink">
            {{ $shift ? $shift->summaryLine() : '09:00–18:00 · 9h work' }}
        </p>
    </div>

    @if ($isEdit && $shift)
        <input type="hidden" name="branch_id" value="{{ $shift->branch_id }}">
        <div class="text-sm">
            <span class="font-medium text-ink">Branch</span>
            <p class="mt-1 rounded-lg border border-rule bg-slate-50 px-3 py-2 text-ink-soft">{{ $shift->branch->name }}</p>
        </div>
    @else
        <div>
            <label for="{{ $drawerId }}-branch" class="block text-sm font-medium text-ink">Branch</label>
            <select id="{{ $drawerId }}-branch" name="branch_id" required data-shift-branch {!! $attr('branch_id') !!} class="mt-1 block w-full">
                @foreach ($branches as $branch)
                    <option value="{{ $branch->id }}" @selected($selectedBranchId === $branch->id)>{{ $branch->name }}</option>
                @endforeach
            </select>
            @if ($showErrors)<x-field-error name="branch_id" />@endif
        </div>
    @endif

    <div>
        <label for="{{ $drawerId }}-department" class="block text-sm font-medium text-ink">Department <span class="font-normal text-ink-soft">(optional)</span></label>
        <select id="{{ $drawerId }}-department" name="department_id" data-shift-department {!! $attr('department_id') !!} class="mt-1 block w-full">
            <option value="">All departments in branch</option>
            @foreach ($departments as $department)
                @if (! $isEdit || $department->branch_id === $shift?->branch_id)
                    <option value="{{ $department->id }}" data-branch-id="{{ $department->branch_id }}" @selected((int) $selectedDeptId === $department->id)>
                        {{ $department->name }}@if (! $isEdit) · {{ $department->branch->name }}@endif
                    </option>
                @endif
            @endforeach
        </select>
        @if ($showErrors)<x-field-error name="department_id" />@endif
    </div>

    <div class="grid grid-cols-2 gap-3">
        <div>
            <label for="{{ $drawerId }}-code" class="block text-sm font-medium text-ink">Shift code</label>
            <input id="{{ $drawerId }}-code" name="code" maxlength="64" required value="{{ $val('code', $defaultCode) }}" placeholder="e.g. DAY" {!! $attr('code') !!} class="mt-1 block w-full uppercase">
            @if ($showErrors)<x-field-error name="code" />@endif
        </div>
        <div>
            <label for="{{ $drawerId }}-name" class="block text-sm font-medium text-ink">Shift name</label>
            <input id="{{ $drawerId }}-name" name="name" maxlength="255" required value="{{ $val('name', $defaultName) }}" placeholder="e.g. Day Shift" {!! $attr('name') !!} class="mt-1 block w-full">
            @if ($showErrors)<x-field-error name="name" />@endif
        </div>
    </div>

    <div class="grid grid-cols-2 gap-3">
        <div>
            <label for="{{ $drawerId }}-start" class="block text-sm font-medium text-ink">Start time</label>
            <input id="{{ $drawerId }}-start" name="starts_at" type="time" required value="{{ $val('starts_at', $defaultStarts) }}" data-shift-start {!! $attr('starts_at') !!} class="mt-1 block w-full">
            @if ($showErrors)<x-field-error name="starts_at" />@endif
        </div>
        <div>
            <label for="{{ $drawerId }}-end" class="block text-sm font-medium text-ink">End time</label>
            <input id="{{ $drawerId }}-end" name="ends_at" type="time" required value="{{ $val('ends_at', $defaultEnds) }}" data-shift-end {!! $attr('ends_at') !!} class="mt-1 block w-full">
            @if ($showErrors)<x-field-error name="ends_at" />@endif
        </div>
    </div>

    <label class="flex items-center gap-2 text-sm text-ink">
        <input type="hidden" name="ends_next_day" value="0">
        <input type="checkbox" name="ends_next_day" value="1" data-shift-overnight @checked($defaultNextDay)>
        Ends on the following day (overnight)
    </label>

    <div class="grid grid-cols-2 gap-3">
        <div>
            <label for="{{ $drawerId }}-break" class="block text-sm font-medium text-ink">Break <span class="font-normal text-ink-soft">(min, optional)</span></label>
            <input id="{{ $drawerId }}-break" name="break_duration_minutes" type="number" min="0" max="1440" value="{{ $val('break_duration_minutes', $shift?->break_duration_minutes) }}" placeholder="0" data-shift-break {!! $attr('break_duration_minutes') !!} class="mt-1 block w-full">
            @if ($showErrors)<x-field-error name="break_duration_minutes" />@endif
        </div>
        <div>
            <label for="{{ $drawerId }}-grace" class="block text-sm font-medium text-ink">Grace <span class="font-normal text-ink-soft">(min, optional)</span></label>
            <input id="{{ $drawerId }}-grace" name="grace_period_minutes" type="number" min="0" max="1440" value="{{ $val('grace_period_minutes', $shift?->grace_period_minutes) }}" placeholder="0" data-shift-grace {!! $attr('grace_period_minutes') !!} class="mt-1 block w-full">
            @if ($showErrors)<x-field-error name="grace_period_minutes" />@endif
        </div>
    </div>

    <fieldset>
        <legend class="text-sm font-medium text-ink">Working days <span class="font-normal text-ink-soft">(optional)</span></legend>
        <div class="mt-2 grid grid-cols-4 gap-2 sm:grid-cols-7">
            @foreach (\App\Models\Shift::WEEKDAYS as $day => $label)
                <label class="flex cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-rule px-2 py-1.5 text-xs font-medium text-ink hover:bg-slate-50 has-[:checked]:border-hazri-700 has-[:checked]:bg-hazri-50">
                    <input type="checkbox" name="scheduled_weekdays[]" value="{{ $day }}" data-shift-day data-day-label="{{ $label }}" @checked(in_array($day, $defaultWeekdays, true)) class="sr-only">
                    <span>{{ $label }}</span>
                </label>
            @endforeach
        </div>
        @if ($showErrors)<x-field-error name="scheduled_weekdays" />@endif
    </fieldset>
</div>
