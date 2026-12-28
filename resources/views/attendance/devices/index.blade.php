@extends('layouts.app')

@section('title', 'ZKTeco devices')
@section('heading', 'Attendance')

@section('content')
    @php
        $devField = fn (string $name) => \App\Support\FieldState::attributes($errors, $name, 'device');
        $devFailed = $errors->getBag('device')->any();
        $bridgeSyncPayload = $canSync
            ? $devices->where('is_active', true)->where('connection_mode', 'bridge')->map(fn ($d) => [
                'id' => $d->id,
                'ip' => $d->ip_address,
                'port' => $d->port,
                'comm_key' => (int) ($d->comm_key ?? 0),
                'auto_ingest_url' => route('biometric.auto-ingest', $d),
                'sync_token' => $d->sync_token,
            ])->values()
            : collect();
    @endphp

    <div class="space-y-5" @if ($bridgeSyncPayload->isNotEmpty()) data-bridge-devices='@json($bridgeSyncPayload)' @endif>
        <div class="flex flex-wrap items-end justify-between gap-3">
            @include('attendance.partials.tabs', ['current' => 'devices.index'])
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('attendance.devices.bridge-script') }}" class="btn btn-quiet">
                    <svg aria-hidden="true" class="size-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M8 2.5v8M4.5 7 8 10.5 11.5 7M3 13.5h10"/></svg>
                    Download PC bridge
                </a>
                <a href="{{ route('attendance.devices.windows-installer') }}" class="btn btn-quiet">
                    <svg aria-hidden="true" class="size-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M8 2.5v8M4.5 7 8 10.5 11.5 7M3 13.5h10"/></svg>
                    Windows auto-start (.bat)
                </a>
                @if ($canSync && $devices->isNotEmpty())
                    <button type="button" data-device-pull-all class="btn btn-quiet">
                        Pull all devices ({{ $devices->count() }})
                    </button>
                @endif
                <button type="button" data-dialog-open="device-guide-drawer" class="btn btn-quiet">Connection guide</button>
                @can('attendance.print')
                    <a href="{{ route('attendance.devices.print', request()->except('page')) }}" target="_blank" rel="noopener" class="btn btn-quiet">Print A4</a>
                @endcan
                @if ($canManage)
                    <button type="button" data-device-new class="btn btn-primary">
                        <svg aria-hidden="true" class="size-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2"><path d="M8 3v10M3 8h10"/></svg>
                        Add ZKTeco device
                    </button>
                @endif
            </div>
        </div>

        {{-- Device list --}}
        @if ($devices->isEmpty())
            <div class="rounded-xl border border-rule bg-white px-6 py-12 text-center">
                <p class="font-semibold text-ink">No ZKTeco devices configured yet.</p>
                <p class="mx-auto mt-1 max-w-md text-sm text-ink-soft">Add your terminal's IP address (e.g. 192.168.1.201) and port (4370) to start pulling attendance punches.</p>
                @if ($canSync && $devices->isNotEmpty())
                    <button type="button" data-device-pull-all class="btn btn-quiet">
                        Pull all devices ({{ $devices->count() }})
                    </button>
                @endif
                <button type="button" data-dialog-open="device-guide-drawer" class="btn btn-quiet">Connection guide</button>
                @can('attendance.print')
                    <a href="{{ route('attendance.devices.print', request()->except('page')) }}" target="_blank" rel="noopener" class="btn btn-quiet">Print A4</a>
                @endcan
                @if ($canManage)
                    <button type="button" data-device-new class="btn btn-primary mt-4">Add your first ZKTeco device</button>
                @endif
            </div>
        @else
            <div class="grid gap-4 lg:grid-cols-2">
                @foreach ($devices as $device)
                    <article class="flex flex-col justify-between rounded-xl border border-rule bg-white p-5">
                        <div>
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <h3 class="text-base font-bold text-ink">{{ $device->name }}</h3>
                                    <p class="mt-0.5 text-xs text-ink-soft">
                                        {{ $device->branch->name }}
                                        · <span class="font-mono text-ink">{{ $device->ip_address }}:{{ $device->port }}</span>
                                        · {{ strtoupper($device->protocol) }}
                                        · {{ $device->connection_mode === 'bridge' ? 'PC Ethernet Bridge' : 'Direct Server LAN' }}
                                    </p>
                                </div>
                                <x-stamp :status="$device->is_active ? 'active' : 'neutral'">{{ $device->is_active ? 'Active' : 'Inactive' }}</x-stamp>
                            </div>

                            <dl class="mt-4 grid grid-cols-2 gap-3 rounded-lg bg-slate-50 px-3 py-2.5 text-xs">
                                <div>
                                    <dt class="text-ink-soft">Serial number</dt>
                                    <dd class="mt-0.5 font-mono font-medium text-ink">{{ $device->serial_number ?: 'Not read yet' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-ink-soft">Punches stored</dt>
                                    <dd class="mt-0.5 font-semibold tabular text-ink">{{ number_format($device->logs_count) }}</dd>
                                </div>
                                <div class="col-span-2">
                                    <dt class="text-ink-soft">Last sync</dt>
                                    <dd class="mt-0.5 text-ink">
                                        @if ($device->last_synced_at)
                                            {{ $device->last_synced_at->format('j M Y, H:i') }} — {{ $device->last_sync_message }}
                                        @else
                                            Never synced
                                        @endif
                                    </dd>
                                </div>
                            </dl>
                            <p class="mt-2 hidden rounded-lg px-3 py-2 text-xs" data-device-feedback="{{ $device->id }}"></p>
                        </div>

                        <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-rule pt-3">
                            @if ($canSync && $device->is_active)
                                <button type="button" class="btn btn-primary px-3 py-1.5 text-xs"
                                    data-device-pull
                                    data-id="{{ $device->id }}"
                                    data-mode="{{ $device->connection_mode }}"
                                    data-ip="{{ $device->ip_address }}"
                                    data-port="{{ $device->port }}"
                                    data-protocol="{{ $device->protocol }}"
                                    data-comm-key="{{ (int) ($device->comm_key ?? 0) }}"
                                    data-pull-url="{{ route('attendance.devices.pull', $device) }}"
                                    data-ingest-url="{{ route('attendance.devices.ingest', $device) }}">
                                    Pull attendance
                                </button>
                                <button type="button" class="btn btn-quiet px-3 py-1.5 text-xs"
                                    data-device-test
                                    data-id="{{ $device->id }}"
                                    data-mode="{{ $device->connection_mode }}"
                                    data-ip="{{ $device->ip_address }}"
                                    data-port="{{ $device->port }}"
                                    data-protocol="{{ $device->protocol }}"
                                    data-comm-key="{{ (int) ($device->comm_key ?? 0) }}"
                                    data-test-url="{{ route('attendance.devices.test', $device) }}">
                                    Test connection
                                </button>
                            @endif
                            @if ($canSync && $devices->isNotEmpty())
                    <button type="button" data-device-pull-all class="btn btn-quiet">
                        Pull all devices ({{ $devices->count() }})
                    </button>
                @endif
                <button type="button" data-dialog-open="device-guide-drawer" class="btn btn-quiet">Connection guide</button>
                @can('attendance.print')
                    <a href="{{ route('attendance.devices.print', request()->except('page')) }}" target="_blank" rel="noopener" class="btn btn-quiet">Print A4</a>
                @endcan
                @if ($canManage)
                                <button type="button" class="btn btn-quiet px-3 py-1.5 text-xs"
                                    data-device-edit
                                    data-action="{{ route('attendance.devices.update', $device) }}"
                                    data-branch="{{ $device->branch_id }}"
                                    data-name="{{ $device->name }}"
                                    data-serial="{{ $device->serial_number ?? '' }}"
                                    data-ip="{{ $device->ip_address }}"
                                    data-port="{{ $device->port }}"
                                    data-protocol="{{ $device->protocol }}"
                                    data-comm-key="{{ $device->comm_key ?? '0' }}"
                                    data-mode="{{ $device->connection_mode }}"
                                    data-shift="{{ $device->default_shift_id ?? '' }}"
                                    data-auto="{{ $device->auto_create_attendance ? '1' : '0' }}"
                                    data-active="{{ $device->is_active ? '1' : '0' }}">
                                    Edit
                                </button>
                                <form method="POST" action="{{ route('attendance.devices.destroy', $device) }}" class="ml-auto"
                                    data-confirm="Remove ZKTeco device “{{ $device->name }}”? Raw punch logs from this device will also be deleted."
                                    data-confirm-title="Remove device?" data-confirm-button="Remove" data-confirm-tone="danger">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-quiet px-3 py-1.5 text-xs text-red-700 hover:bg-red-50">Remove</button>
                                </form>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        @endif

        {{-- Recent raw punches --}}
        <section class="overflow-hidden rounded-xl border border-rule bg-white">
            <header class="flex flex-wrap items-center justify-between gap-3 border-b border-rule px-5 py-3.5">
                <h2 class="font-semibold">Synced device punches ({{ number_format($logs->total()) }})</h2>
                <form method="GET" action="{{ route('attendance.devices.index') }}" class="flex flex-wrap items-center gap-2">
                    <input type="date" name="log_date" value="{{ $logFilters['log_date'] ?? '' }}" aria-label="Filter punches by date" class="rounded-lg border-slate-300 text-xs">
                    <select name="log_sort" aria-label="Sort punches" class="rounded-lg border-slate-300 text-xs" onchange="this.form.submit()">
                        <option value="punched_desc" @selected(($logSort ?? 'punched_desc') === 'punched_desc')>Newest first (date &amp; time)</option>
                        <option value="punched_asc" @selected(($logSort ?? 'punched_desc') === 'punched_asc')>Oldest first (date &amp; time)</option>
                        <option value="employee" @selected(($logSort ?? 'punched_desc') === 'employee')>By Device PIN</option>
                    </select>
                    <button type="submit" class="btn btn-quiet px-2.5 py-1 text-xs">Filter</button>
                    @if (! empty($logFilters['log_date']))
                        <a href="{{ route('attendance.devices.index', ['log_sort' => $logSort ?? 'punched_desc']) }}" class="text-xs font-medium text-hazri-800 underline">Clear</a>
                    @endif
                </form>
            </header>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-rule bg-slate-50 text-xs font-semibold uppercase tracking-wide text-ink-soft">
                        <tr>
                            <th class="px-4 py-2.5">Punch time</th>
                            <th class="px-4 py-2.5">Device</th>
                            <th class="px-4 py-2.5">Device PIN</th>
                            <th class="px-4 py-2.5">Employee</th>
                            <th class="px-4 py-2.5">Type</th>
                            <th class="px-4 py-2.5">Attendance record</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-rule">
                        @forelse ($logs as $log)
                            <tr class="hover:bg-hazri-50/40">
                                <td class="whitespace-nowrap px-4 py-3 font-medium tabular">{{ $log->punched_at->format('j M Y, H:i:s') }}</td>
                                <td class="px-4 py-3 text-ink-soft">{{ $log->device?->name }}</td>
                                <td class="px-4 py-3 font-mono text-xs">{{ $log->device_user_id }}</td>
                                <td class="px-4 py-3">
                                    @if ($log->employee)
                                        <span class="font-medium text-ink">{{ $log->employee->employee_code }} · {{ $log->employee->full_name }}</span>
                                    @else
                                        <span class="text-xs text-amber-800">Unmatched PIN</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-xs text-ink-soft">{{ $log->punchStateLabel() }}</td>
                                <td class="px-4 py-3">
                                    @if ($log->attendanceRecord)
                                        <a href="{{ route('attendance.show', $log->attendanceRecord) }}" class="text-xs font-semibold text-hazri-800 hover:underline">
                                            {{ $log->attendanceRecord->work_date->format('j M Y') }} ({{ $log->attendanceRecord->workflow_state }})
                                        </a>
                                    @else
                                        <span class="text-xs text-ink-soft">Log only</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-5 py-8 text-center text-ink-soft">No device punches synced yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($logs->hasPages())<div class="border-t border-rule px-5 py-3">{{ $logs->links() }}</div>@endif
        </section>
    </div>

    {{-- Connection guide drawer --}}
    <dialog id="device-guide-drawer" data-dialog aria-labelledby="device-guide-title"
        class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-lg border-l border-rule bg-white p-0 text-ink shadow-2xl">
        <div class="flex h-full flex-col">
            <header class="flex items-center justify-between border-b border-rule px-5 py-4">
                <div>
                    <h2 id="device-guide-title" class="text-base font-semibold">ZKTeco connection guide</h2>
                    <p class="text-xs text-ink-soft">Choose bridge-free Cloud Push, Direct IP, or local Ethernet Bridge.</p>
                </div>
                <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">
                    <svg aria-hidden="true" class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg>
                </button>
            </header>
            <div class="flex-1 space-y-4 overflow-y-auto px-5 py-5 text-sm">
                <div class="flex items-center justify-between rounded-lg border border-rule bg-slate-50 px-3.5 py-2.5">
                    <span class="text-xs font-medium text-ink">Local PC bridge status</span>
                    <span data-bridge-status class="stamp stamp-neutral">Checking PC bridge…</span>
                </div>

                <section class="rounded-xl border border-emerald-200 bg-emerald-50/70 p-4 text-xs text-emerald-950">
                    <h3 class="text-sm font-semibold">1. Bridge-free Cloud Push (ADMS — Recommended)</h3>
                    <p class="mt-1">Works 24/7 across multiple offices without any PC or router port forwarding:</p>
                    <ol class="mt-2 list-decimal space-y-1 pl-4">
                        <li>Pull or test the device once via Ethernet so Hazri saves its <strong>Serial Number</strong> automatically (or enter it in Edit).</li>
                        <li>On the ZKTeco screen, go to <strong>Comm. → Cloud Server Setting (ADMS)</strong>.</li>
                        <li>Set <strong>Server Mode = ADMS</strong>, <strong>Enable Domain Name = ON</strong>, <strong>Server Address = <code class="font-mono">hr.tahafaisal.me</code></strong>, <strong>Port = <code class="font-mono">443</code></strong>.</li>
                    </ol>
                </section>

                <section class="rounded-xl border border-rule bg-white p-4 text-xs text-ink-soft">
                    <h3 class="text-sm font-semibold text-ink">2. Direct Server LAN (IP + Port, no bridge)</h3>
                    <p class="mt-1">Forward TCP port <code class="font-mono text-ink">4370</code> on your office router to the ZKTeco device's LAN IP, set Connection mode to <strong>Direct Server LAN</strong>, and enter your office's public IP/DDNS + Comm Key.</p>
                </section>

                <section class="rounded-xl border border-rule bg-white p-4 text-xs text-ink-soft">
                    <h3 class="text-sm font-semibold text-ink">3. Local PC Ethernet Bridge</h3>
                    <p class="mt-1">Use when devices are only reachable on local Ethernet (<code class="font-mono text-ink">192.168.x.x</code>). Download the PC bridge or Windows auto-start (<code class="font-mono text-ink">.bat</code>), then click <strong>Pull attendance</strong> or <strong>Pull all devices</strong>.</p>
                </section>

                <section class="rounded-xl border border-rule bg-white p-4 text-xs text-ink-soft">
                    <h3 class="text-sm font-semibold text-ink">Employee PIN matching &amp; auto-recording</h3>
                    <p class="mt-1">Device PINs match employee codes automatically (e.g. PIN <code class="font-mono text-ink">11</code> matches <code class="font-mono text-ink">LHR-011</code> or <code class="font-mono text-ink">11</code>). Earliest punch becomes check-in, latest punch becomes check-out, and records are marked reviewed immediately without going to Approvals.</p>
                </section>
            </div>
            <footer class="border-t border-rule px-5 py-3 text-right">
                <button type="button" data-dialog-close class="btn btn-quiet">Close</button>
            </footer>
        </div>
    </dialog>

    {{-- Add / Edit ZKTeco device drawer --}}
    @if ($canManage)
        <dialog id="device-drawer" data-dialog @if ($devFailed) data-open-on-load @endif aria-labelledby="device-drawer-title"
            class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-md border-l border-rule bg-white p-0 text-ink shadow-2xl">
            <form method="POST" action="{{ route('attendance.devices.store') }}" class="flex h-full flex-col" data-device-form
                data-store-url="{{ route('attendance.devices.store') }}">
                @csrf
                <input type="hidden" name="_method" value="POST" data-device-method>
                <header class="flex items-center justify-between border-b border-rule px-5 py-4">
                    <div>
                        <h2 id="device-drawer-title" class="text-base font-semibold" data-device-heading>Add ZKTeco device</h2>
                        <p class="text-xs text-ink-soft">Standard ZKTeco Ethernet port is 4370 (TCP).</p>
                    </div>
                    <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">
                        <svg aria-hidden="true" class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg>
                    </button>
                </header>
                <div class="flex-1 space-y-4 overflow-y-auto px-5 py-5">
                    <div>
                        <label for="dev-branch" class="text-sm font-medium">Branch</label>
                        <select id="dev-branch" name="branch_id" required {!! $devField('branch_id') !!} class="mt-1 w-full text-sm">
                            @foreach ($branches as $branch)<option value="{{ $branch->id }}" @selected(old('branch_id') == $branch->id)>{{ $branch->name }}</option>@endforeach
                        </select>
                        <x-field-error name="branch_id" bag="device" />
                    </div>
                    <div>
                        <label for="dev-name" class="text-sm font-medium">Device name</label>
                        <input id="dev-name" name="name" value="{{ old('name') }}" required maxlength="255" placeholder="e.g. Main Gate ZKTeco K40" {!! $devField('name') !!} class="mt-1 w-full text-sm">
                        <x-field-error name="name" bag="device" />
                    </div>
                    <div>
                        <label for="dev-serial" class="text-sm font-medium">Serial number <span class="font-normal text-ink-soft">(required for ADMS Cloud Push)</span></label>
                        <input id="dev-serial" name="serial_number" value="{{ old('serial_number') }}" maxlength="100" placeholder="e.g. CQZ7214560123" {!! $devField('serial_number') !!} class="mt-1 w-full font-mono text-sm">
                        <x-field-error name="serial_number" bag="device" />
                    </div>
                    <div class="grid grid-cols-3 gap-3">
                        <div class="col-span-2">
                            <label for="dev-ip" class="text-sm font-medium">IP address</label>
                            <input id="dev-ip" name="ip_address" value="{{ old('ip_address', '192.168.1.201') }}" required maxlength="64" placeholder="192.168.1.201" {!! $devField('ip_address') !!} class="mt-1 w-full font-mono text-sm">
                            <x-field-error name="ip_address" bag="device" />
                        </div>
                        <div>
                            <label for="dev-port" class="text-sm font-medium">Port</label>
                            <input id="dev-port" name="port" type="number" min="1" max="65535" value="{{ old('port', 4370) }}" required {!! $devField('port') !!} class="mt-1 w-full font-mono text-sm">
                            <x-field-error name="port" bag="device" />
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="dev-proto" class="text-sm font-medium">Protocol</label>
                            <select id="dev-proto" name="protocol" required class="mt-1 w-full text-sm">
                                <option value="tcp" @selected(old('protocol', 'tcp') === 'tcp')>TCP (recommended)</option>
                                <option value="udp" @selected(old('protocol') === 'udp')>UDP</option>
                            </select>
                        </div>
                        <div>
                            <label for="dev-key" class="text-sm font-medium">CommKey <span class="font-normal text-ink-soft">(PIN)</span></label>
                            <input id="dev-key" name="comm_key" value="{{ old('comm_key', '0') }}" maxlength="32" class="mt-1 w-full font-mono text-sm">
                        </div>
                    </div>
                    <div>
                        <label for="dev-mode" class="text-sm font-medium">Connection mode</label>
                        <select id="dev-mode" name="connection_mode" required class="mt-1 w-full text-sm">
                            <option value="bridge" @selected(old('connection_mode', 'bridge') === 'bridge')>PC Ethernet Bridge (for hr.tahafaisal.me)</option>
                            <option value="direct" @selected(old('connection_mode') === 'direct')>Direct Server LAN (same network)</option>
                        </select>
                    </div>
                    <div>
                        <label for="dev-shift" class="text-sm font-medium">Fallback shift <span class="font-normal text-ink-soft">(optional)</span></label>
                        <select id="dev-shift" name="default_shift_id" class="mt-1 w-full text-sm">
                            <option value="">Use employee's assigned shift</option>
                            @foreach ($shifts as $shift)<option value="{{ $shift->id }}" @selected(old('default_shift_id') == $shift->id)>{{ $shift->branchLabel() }} · {{ $shift->code }} · {{ $shift->name }}</option>@endforeach
                        </select>
                    </div>
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" name="auto_create_attendance" value="1" @checked(old('auto_create_attendance', '1') === '1')>
                        <span>Automatically create/update attendance records on pull</span>
                    </label>
                    <label class="flex items-center gap-2 text-sm" data-device-active-wrap hidden>
                        <input type="checkbox" name="is_active" value="1" checked>
                        <span>Device active</span>
                    </label>
                </div>
                <footer class="flex justify-end gap-2 border-t border-rule px-5 py-4">
                    <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                    <button class="btn btn-primary" data-device-submit>Save device</button>
                </footer>
            </form>
        </dialog>
    @endif
@endsection
