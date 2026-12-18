<dialog id="csv-guide" role="dialog" data-dialog aria-labelledby="csv-guide-title"
    class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-2xl border-l border-rule bg-white p-0 text-ink shadow-2xl">
    <div class="flex h-full flex-col">
        <header class="flex items-center justify-between border-b border-rule px-5 py-4">
            <div>
                <h2 id="csv-guide-title" class="text-base font-semibold">Employee CSV format guide</h2>
                <p class="mt-0.5 text-xs text-ink-soft">UTF-8 CSV · up to 250 data rows · max 2 MiB</p>
            </div>
            <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">
                <svg aria-hidden="true" class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg>
            </button>
        </header>

        <div class="flex-1 space-y-5 overflow-y-auto px-5 py-5 text-sm">
            <div class="rounded-xl border border-rule bg-paper/60 p-4">
                <p class="font-semibold text-ink">How import &amp; export columns work</p>
                <p class="mt-1 text-ink-soft">
                    Every import is validated and previewed first before any employee is created. Rows with errors are skipped and can be downloaded in an error report.
                    Branch codes are matched against your assigned active branches.
                </p>
            </div>

            <div class="overflow-hidden rounded-xl border border-rule">
                <table class="w-full text-left text-xs sm:text-sm">
                    <thead class="border-b border-rule bg-slate-50 text-xs font-semibold uppercase tracking-wide text-ink-soft">
                        <tr>
                            <th scope="col" class="px-3 py-2.5">Column</th>
                            <th scope="col" class="px-3 py-2.5">Requirement</th>
                            <th scope="col" class="px-3 py-2.5">Format &amp; allowed values</th>
                            <th scope="col" class="px-3 py-2.5">Example</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-rule">
                        @foreach ([
                            ['name' => 'employee_code', 'req' => 'Required', 'tone' => 'moving', 'format' => 'Unique text, max 64 chars (auto-uppercased)', 'example' => 'LHR-0142'],
                            ['name' => 'full_name', 'req' => 'Required', 'tone' => 'moving', 'format' => 'Employee full name, max 255 chars', 'example' => 'Ayesha Khan'],
                            ['name' => 'branch_code', 'req' => 'Required', 'tone' => 'moving', 'format' => 'Active assigned branch code', 'example' => 'LHR'],
                            ['name' => 'department', 'req' => 'Required header', 'tone' => 'neutral', 'format' => 'Active department name in that branch (may be blank)', 'example' => 'Operations'],
                            ['name' => 'designation', 'req' => 'Required', 'tone' => 'moving', 'format' => 'Active designation name', 'example' => 'Shift Lead'],
                            ['name' => 'joining_date', 'req' => 'Required', 'tone' => 'moving', 'format' => 'ISO date YYYY-MM-DD', 'example' => '2026-01-15'],
                            ['name' => 'employment_type', 'req' => 'Required', 'tone' => 'moving', 'format' => 'Text up to 64 chars (e.g. Full-time, Part-time, Contract, Intern)', 'example' => 'Full-time'],
                            ['name' => 'branch', 'req' => 'Ignored', 'tone' => 'neutral', 'format' => 'Exported for readability; ignored on import', 'example' => 'Lahore Main'],
                            ['name' => 'status', 'req' => 'Ignored', 'tone' => 'neutral', 'format' => 'Imported employees always start as active', 'example' => 'active'],
                            ['name' => 'email', 'req' => 'Ignored', 'tone' => 'neutral', 'format' => 'Exported if permitted; ignored on import (add in profile)', 'example' => 'ayesha@example.com'],
                            ['name' => 'phone', 'req' => 'Ignored', 'tone' => 'neutral', 'format' => 'Exported if permitted; ignored on import (add in profile)', 'example' => '03001234567'],
                        ] as $col)
                            <tr>
                                <td class="px-3 py-2.5 font-mono text-xs font-semibold text-ink">{{ $col['name'] }}</td>
                                <td class="px-3 py-2.5">
                                    <span class="inline-block rounded px-1.5 py-0.5 text-[11px] font-semibold {{ $col['tone'] === 'moving' ? 'bg-hazri-50 text-hazri-800' : 'bg-slate-100 text-ink-soft' }}">
                                        {{ $col['req'] }}
                                    </span>
                                </td>
                                <td class="px-3 py-2.5 text-ink-soft">{{ $col['format'] }}</td>
                                <td class="px-3 py-2.5 font-mono text-xs text-ink">{{ $col['example'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Sample CSV snippet</p>
                <pre class="mt-1.5 overflow-x-auto rounded-lg border border-rule bg-slate-50 p-3 font-mono text-xs text-ink">employee_code,full_name,branch_code,department,designation,joining_date,employment_type
LHR-0142,Ayesha Khan,LHR,Operations,Shift Lead,2026-01-15,Full-time
KHI-0088,Bilal Ahmed,KHI,,Cashier,2026-02-01,Part-time</pre>
            </div>
        </div>

        <footer class="flex flex-wrap items-center justify-between gap-2 border-t border-rule px-5 py-4">
            @can('employees.import')
                <a href="{{ route('employees.imports.template') }}" class="btn btn-primary">
                    <svg aria-hidden="true" class="size-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M8 2.5v8M4.5 7 8 10.5 11.5 7M3 13.5h10"/></svg>
                    Download CSV template
                </a>
            @endcan
            <button type="button" data-dialog-close class="btn btn-quiet ml-auto">Close</button>
        </footer>
    </div>
</dialog>
