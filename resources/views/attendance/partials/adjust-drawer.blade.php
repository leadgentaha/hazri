{{-- Shared manual adjustment drawer for an entered or returned attendance record. --}}
@can('attendance.update')
    <dialog id="adjust-record" data-dialog data-adjust-dialog aria-labelledby="adjust-title"
        class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-md border-l border-rule bg-white p-0 text-ink shadow-2xl">
        <form method="POST" action="#" class="flex h-full flex-col" data-adjust-form>
            @csrf
            @method('PUT')
            <input type="hidden" name="redirect_to" value="{{ url()->full() }}">
            <header class="flex items-center justify-between border-b border-rule px-5 py-4">
                <div>
                    <h2 id="adjust-title" class="text-base font-semibold">Manual adjustment</h2>
                    <p class="text-xs text-ink-soft" data-adjust-subtitle></p>
                </div>
                <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">
                    <svg aria-hidden="true" class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg>
                </button>
            </header>
            <div class="flex-1 space-y-4 overflow-y-auto px-5 py-5">
                <p class="rounded-lg bg-slate-50 px-3 py-2 text-xs leading-5 text-ink-soft">
                    Every manual adjustment requires a reason. Previous values are preserved in encrypted version history.
                </p>
                <div>
                    <label for="adj-status" class="text-sm font-medium">Attendance status</label>
                    <select id="adj-status" name="status_option_id" required class="mt-1 w-full text-sm" data-adjust-status>
                        @foreach ($statusOptions as $option)
                            <option value="{{ $option->id }}" data-branch="{{ $option->branch_id }}">{{ $option->label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="adj-in" class="text-sm font-medium">Check-in</label>
                        <input id="adj-in" type="time" name="check_in" class="mt-1 w-full text-sm" data-adjust-in>
                    </div>
                    <div>
                        <label for="adj-out" class="text-sm font-medium">Check-out</label>
                        <input id="adj-out" type="time" name="check_out" class="mt-1 w-full text-sm" data-adjust-out>
                    </div>
                </div>
                <div>
                    <label for="adj-note" class="text-sm font-medium">Note <span class="font-normal text-ink-soft">(optional)</span></label>
                    <textarea id="adj-note" name="note" rows="2" maxlength="5000" class="mt-1 w-full text-sm" data-adjust-note></textarea>
                </div>
                <div>
                    <label for="adj-reason" class="text-sm font-medium">Adjustment reason</label>
                    <textarea id="adj-reason" name="correction_reason" rows="2" maxlength="2000" required class="mt-1 w-full text-sm" data-adjust-reason placeholder="Why is this record being adjusted?"></textarea>
                    <div class="mt-2 flex flex-wrap gap-1.5">
                        @foreach (['Biometric / clock correction', 'Approved late arrival', 'Supervisor verification', 'Data entry correction'] as $preset)
                            <button type="button" data-adjust-preset="{{ $preset }}" class="rounded-full border border-rule px-2.5 py-0.5 text-xs text-ink-soft hover:border-slate-300 hover:text-ink">{{ $preset }}</button>
                        @endforeach
                    </div>
                </div>
            </div>
            <footer class="flex justify-end gap-2 border-t border-rule px-5 py-4">
                <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                <button class="btn btn-primary">Save adjustment</button>
            </footer>
        </form>
    </dialog>
@endcan
