<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\BiometricAttendanceLog;
use App\Models\BiometricDevice;
use App\Models\Branch;
use App\Models\Shift;
use App\Services\Biometric\BiometricSyncService;
use App\Services\Biometric\ZKTecoClient;
use App\Support\Toast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BiometricDeviceController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('attendance.view'), 403);
        $branchIds = $request->user()->visibleBranchIds();

        $devices = BiometricDevice::query()
            ->whereIn('branch_id', $branchIds)
            ->with(['branch:id,name', 'defaultShift:id,code,name'])
            ->withCount('logs')
            ->orderBy('name')
            ->get();

        $logFilters = $request->validate([
            'log_date' => ['nullable', 'date_format:Y-m-d'],
            'log_sort' => ['nullable', Rule::in(['punched_desc', 'punched_asc', 'employee'])],
        ]);
        $logSort = $logFilters['log_sort'] ?? 'punched_desc';

        $logsQuery = BiometricAttendanceLog::query()
            ->whereHas('device', fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->when($logFilters['log_date'] ?? null, fn ($q, string $date) => $q->whereDate('punched_at', $date))
            ->with(['device:id,name,branch_id', 'employee:id,employee_code,full_name', 'attendanceRecord:id,work_date,workflow_state']);

        $logsQuery = match ($logSort) {
            'punched_asc' => $logsQuery->orderBy('punched_at'),
            'employee' => $logsQuery->orderBy('device_user_id')->orderByDesc('punched_at'),
            default => $logsQuery->orderByDesc('punched_at'),
        };

        $logs = $logsQuery->paginate(25)->withQueryString();

        return view('attendance.devices.index', [
            'devices' => $devices,
            'logs' => $logs,
            'logFilters' => $logFilters,
            'logSort' => $logSort,
            'branches' => Branch::query()->whereIn('id', $branchIds)->where('is_active', true)->orderBy('name')->get(),
            'shifts' => Shift::query()->whereIn('branch_id', $branchIds)->where('is_active', true)->with('branch:id,name')->orderBy('name')->get(),
            'canManage' => $request->user()->can('attendance.policy.manage'),
            'canSync' => $request->user()->can('attendance.create'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('attendance.policy.manage'), 403);
        $data = $this->validateDevice($request);

        $device = BiometricDevice::query()->create([
            ...$data,
            'comm_key' => (string) ($data['comm_key'] ?? '0'),
            'auto_create_attendance' => (bool) ($data['auto_create_attendance'] ?? true),
            'is_active' => true,
            'created_by' => $request->user()->id,
        ]);

        $this->audit($request, 'biometric.device_created', $device, ['ip' => $device->ip_address, 'port' => $device->port]);

        return redirect()->route('attendance.devices.index')
            ->with('toast', Toast::success('ZKTeco device added', "{$device->name} ({$device->ip_address}:{$device->port}) is ready."));
    }

    public function update(Request $request, BiometricDevice $device): RedirectResponse
    {
        abort_unless($request->user()->can('attendance.policy.manage'), 403);
        $this->authorizeDevice($request, $device);
        $data = $this->validateDevice($request);

        $device->update([
            ...$data,
            'comm_key' => (string) ($data['comm_key'] ?? '0'),
            'auto_create_attendance' => (bool) ($data['auto_create_attendance'] ?? false),
            'is_active' => (bool) ($data['is_active'] ?? $device->is_active),
        ]);

        $this->audit($request, 'biometric.device_updated', $device, ['ip' => $device->ip_address, 'port' => $device->port]);

        return redirect()->route('attendance.devices.index')
            ->with('toast', Toast::success('Device updated', $device->name));
    }

    public function destroy(Request $request, BiometricDevice $device): RedirectResponse
    {
        abort_unless($request->user()->can('attendance.policy.manage'), 403);
        $this->authorizeDevice($request, $device);
        $name = $device->name;
        $this->audit($request, 'biometric.device_deleted', $device, ['name' => $name]);
        $device->delete();

        return redirect()->route('attendance.devices.index')
            ->with('toast', Toast::info('Device removed', "{$name} was deleted."));
    }

    public function test(Request $request, BiometricDevice $device): JsonResponse
    {
        abort_unless($request->user()->can('attendance.create'), 403);
        $this->authorizeDevice($request, $device);

        $client = new ZKTecoClient(
            $device->ip_address,
            $device->port,
            $device->protocol,
            (int) ($device->comm_key ?? 0),
        );
        $result = $client->testConnection();

        if ($result['ok'] && $result['serial_number']) {
            $device->update(['serial_number' => $result['serial_number']]);
        }

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function pull(Request $request, BiometricDevice $device, BiometricSyncService $sync): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->can('attendance.create'), 403);
        $this->authorizeDevice($request, $device);

        try {
            $client = new ZKTecoClient(
                $device->ip_address,
                $device->port,
                $device->protocol,
                (int) ($device->comm_key ?? 0),
            );
            $punches = $client->pullAttendanceLogs();
            $summary = $sync->ingest($device, $punches, $request->user()->id, $request->ip());

            if ($request->expectsJson()) {
                return response()->json(['ok' => true, 'summary' => $summary]);
            }

            return back()->with('toast', Toast::success(
                'Attendance pulled from '.$device->name,
                "{$summary['received']} punch(es) read · {$summary['attendance_created']} created, {$summary['attendance_updated']} updated."
            ));
        } catch (\Throwable $e) {
            $device->update([
                'last_synced_at' => now(),
                'last_sync_status' => 'error',
                'last_sync_message' => $e->getMessage(),
            ]);

            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
            }

            return back()->with('toast', Toast::error('Could not reach ZKTeco device', $e->getMessage()));
        }
    }

    public function ingest(Request $request, BiometricDevice $device, BiometricSyncService $sync): JsonResponse
    {
        abort_unless($request->user()->can('attendance.create'), 403);
        $this->authorizeDevice($request, $device);

        $data = $request->validate([
            'serial_number' => ['nullable', 'string', 'max:100'],
            'punches' => ['required', 'array', 'max:10000'],
            'punches.*.device_user_id' => ['required', 'string', 'max:64'],
            'punches.*.punched_at' => ['required', 'date'],
            'punches.*.punch_state' => ['nullable', 'integer', 'min:0', 'max:255'],
            'punches.*.verify_mode' => ['nullable', 'integer', 'min:0', 'max:255'],
        ]);

        if (! empty($data['serial_number'])) {
            $device->update(['serial_number' => $data['serial_number']]);
        }

        $summary = $sync->ingest($device, $data['punches'], $request->user()->id, $request->ip());

        return response()->json([
            'ok' => true,
            'summary' => $summary,
            'message' => "{$summary['received']} punch(es) synced · {$summary['attendance_created']} created, {$summary['attendance_updated']} updated.",
        ]);
    }

    public function bridgeScript(Request $request): Response
    {
        abort_unless($request->user()->can('attendance.view'), 403);

        return response($this->bridgeScriptSource(), 200, [
            'Content-Type' => 'application/javascript; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="hazri-zkteco-bridge.mjs"',
        ]);
    }

    public function windowsInstaller(Request $request): Response
    {
        abort_unless($request->user()->can('attendance.view'), 403);
        $bridgeB64 = base64_encode($this->bridgeScriptSource());
        $vbs = implode("\r\n", [
            'Set sh = CreateObject("WScript.Shell")',
            'home = sh.ExpandEnvironmentStrings("%USERPROFILE%")',
            'cmd = "cmd /c node """ & home & "\.hazri\hazri-zkteco-bridge.mjs"" > """ & home & "\.hazri\bridge.log"" 2>&1"',
            'sh.Run cmd, 0, False',
            '',
        ]);
        $vbsB64 = base64_encode($vbs);

        $bat = <<<BAT
@echo off
setlocal
set "HAZRI_DIR=%USERPROFILE%\.hazri"
if not exist "%HAZRI_DIR%" mkdir "%HAZRI_DIR%"

where node >nul 2>nul
if errorlevel 1 (
    echo Node.js is not installed. Please install Node.js 18+ from https://nodejs.org and run this again.
    pause
    exit /b 1
)

powershell -NoProfile -Command "[IO.File]::WriteAllBytes('%HAZRI_DIR%\hazri-zkteco-bridge.mjs', [Convert]::FromBase64String('{$bridgeB64}')); [IO.File]::WriteAllBytes('%HAZRI_DIR%\hazri-bridge-silent.vbs', [Convert]::FromBase64String('{$vbsB64}'))"
if errorlevel 1 (
    echo Failed to write bridge files into %HAZRI_DIR%.
    pause
    exit /b 1
)

schtasks /Create /TN "HazriZKTecoBridge" /TR "wscript.exe \"%HAZRI_DIR%\hazri-bridge-silent.vbs\"" /SC ONLOGON /RL LIMITED /F >nul
wscript.exe "%HAZRI_DIR%\hazri-bridge-silent.vbs"

timeout /t 2 /nobreak >nul
powershell -NoProfile -Command "try { \$r = Invoke-RestMethod -Uri 'http://127.0.0.1:4375/health' -TimeoutSec 3; if (\$r.ok) { Write-Host 'SUCCESS: Hazri ZKTeco Bridge is running in the background (http://127.0.0.1:4375).' -ForegroundColor Green } else { throw 'Not ok' } } catch { Write-Host 'WARNING: Bridge did not respond yet. Check %HAZRI_DIR%\bridge.log' -ForegroundColor Yellow }"
echo It will auto-start every time you sign in to Windows (no restart or terminal needed).
echo.
pause
BAT;

        return response(str_replace("\n", "\r\n", $bat), 200, [
            'Content-Type' => 'application/x-msdos-program',
            'Content-Disposition' => 'attachment; filename="install-hazri-zkteco-bridge.bat"',
        ]);
    }

    private function bridgeScriptSource(): string
    {
        return <<<'JS'
#!/usr/bin/env node
/**
 * Hazri ZKTeco Local Ethernet Bridge (zero dependencies, Node 18+).
 * Run on the PC connected via Ethernet to your ZKTeco device(s):
 *   node hazri-zkteco-bridge.mjs
 * Then open https://hr.tahafaisal.me/attendance/devices and click "Pull attendance".
 */
import http from 'node:http';
import net from 'node:net';
import dgram from 'node:dgram';

const PORT = 4375;
const CMD = { CONNECT: 1000, EXIT: 1001, ENABLE: 1002, DISABLE: 1003, SERIAL: 11, ATTLOG_RRQ: 13, AUTH: 1102, PREPARE: 1500, DATA: 1501, FREE: 1502, ACK_OK: 2000, ACK_UNAUTH: 2005 };

function checksum(buf) {
    let sum = 0;
    for (let i = 0; i + 1 < buf.length; i += 2) sum += buf.readUInt16LE(i);
    if (buf.length % 2 === 1) sum += buf[buf.length - 1];
    while (sum > 0xffff) sum = (sum & 0xffff) + (sum >> 16);
    return (~sum) & 0xffff;
}

function makePacket(command, sessionId, replyId, data = Buffer.alloc(0)) {
    const hdr = Buffer.alloc(8 + data.length);
    hdr.writeUInt16LE(command, 0);
    hdr.writeUInt16LE(0, 2);
    hdr.writeUInt16LE(sessionId, 4);
    hdr.writeUInt16LE(replyId, 6);
    if (data.length) data.copy(hdr, 8);
    hdr.writeUInt16LE(checksum(hdr), 2);
    return hdr;
}

function makeCommKey(key, sessionId, ticks = 50) {
    let k = 0n;
    const bigKey = BigInt(key);
    for (let i = 0n; i < 32n; i++) k = (k << 1n) | ((bigKey & (1n << i)) ? 1n : 0n);
    k = (k + BigInt(sessionId)) & 0xffffffffn;
    const b = Buffer.alloc(4);
    b.writeUInt32LE(Number(k), 0);
    const x = [b[0] ^ 0x5a, b[1] ^ 0x4b, b[2] ^ 0x53, b[3] ^ 0x4f];
    const swap = [x[2], x[3], x[0], x[1]];
    const t = ticks & 0xff;
    return Buffer.from([swap[0] ^ t, swap[1] ^ t, t, swap[3] ^ t]);
}

function decodeTime(t) {
    const sec = t % 60; t = Math.floor(t / 60);
    const min = t % 60; t = Math.floor(t / 60);
    const hr = t % 24; t = Math.floor(t / 24);
    const day = (t % 31) + 1; t = Math.floor(t / 31);
    const mon = (t % 12) + 1;
    const yr = Math.floor(t / 12) + 2000;
    const p = (n) => String(n).padStart(2, '0');
    return `${yr}-${p(mon)}-${p(day)} ${p(hr)}:${p(min)}:${p(sec)}`;
}

function parseAttLog(payload) {
    if (payload.length < 4) return [];
    const data = payload.subarray(4);
    const rows = [];
    if (data.length >= 40 && data.length % 40 === 0) {
        for (let off = 0; off < data.length; off += 40) {
            const uid = data.subarray(off + 2, off + 26).toString('utf8').replace(/\0/g, '').trim();
            const verify_mode = data[off + 26];
            const punched_at = decodeTime(data.readUInt32LE(off + 27));
            const punch_state = data[off + 31];
            if (uid) rows.push({ device_user_id: uid, punched_at, punch_state, verify_mode });
        }
    } else if (data.length >= 16 && data.length % 16 === 0) {
        for (let off = 0; off < data.length; off += 16) {
            const uid = String(data.readUInt16LE(off));
            const verify_mode = data[off + 2];
            const punch_state = data[off + 3];
            const punched_at = decodeTime(data.readUInt32LE(off + 4));
            rows.push({ device_user_id: uid, punched_at, punch_state, verify_mode });
        }
    }
    return rows;
}

async function queryTcp({ ip, port = 4370, comm_key = 0, mode = 'pull' }) {
    return new Promise((resolve, reject) => {
        const sock = net.createConnection({ host: ip, port: Number(port) });
        sock.setTimeout(5000);
        let buf = Buffer.alloc(0);
        const waiters = [];
        sock.on('data', (chunk) => {
            buf = Buffer.concat([buf, chunk]);
            while (waiters.length && buf.length >= 8) {
                const len = buf.readUInt32LE(4);
                if (buf.length < 8 + len) break;
                const pkt = buf.subarray(8, 8 + len);
                buf = buf.subarray(8 + len);
                waiters.shift()({
                    command: pkt.readUInt16LE(0),
                    session_id: pkt.readUInt16LE(4),
                    reply_id: pkt.readUInt16LE(6),
                    data: pkt.subarray(8),
                });
            }
        });
        const recv = () => new Promise((res) => waiters.push(res));
        let sessionId = 0, replyId = 65535;
        const send = (cmd, data = Buffer.alloc(0)) => {
            replyId = (replyId + 1) % 65536;
            const pkt = makePacket(cmd, sessionId, replyId, data);
            const wrap = Buffer.alloc(8 + pkt.length);
            wrap.writeUInt16LE(0x5050, 0);
            wrap.writeUInt16LE(0x7d82, 2);
            wrap.writeUInt32LE(pkt.length, 4);
            pkt.copy(wrap, 8);
            sock.write(wrap);
            return recv();
        };
        sock.on('timeout', () => { sock.destroy(); reject(new Error(`Timed out reaching ${ip}:${port}`)); });
        sock.on('error', (err) => reject(err));
        sock.on('connect', async () => {
            try {
                const c = await send(CMD.CONNECT);
                sessionId = c.session_id;
                if (c.command === CMD.ACK_UNAUTH) {
                    const a = await send(CMD.AUTH, makeCommKey(comm_key, sessionId));
                    if (a.command !== CMD.ACK_OK) throw new Error('Invalid CommKey');
                }
                let serial = null;
                try {
                    const sn = await send(CMD.SERIAL, Buffer.from('~SerialNumber\0'));
                    const txt = sn.data.toString('utf8').replace(/\0/g, '').trim();
                    serial = txt.includes('=') ? txt.split('=')[1].trim() : (txt || null);
                } catch {}
                if (mode === 'test') {
                    await send(CMD.EXIT).catch(() => {});
                    sock.end();
                    return resolve({ ok: true, serial_number: serial, message: serial ? `Connected (SN: ${serial}).` : 'Connected to ZKTeco device.' });
                }
                await send(CMD.DISABLE);
                const r = await send(CMD.ATTLOG_RRQ);
                let payload = Buffer.alloc(0);
                if (r.command === CMD.DATA) {
                    payload = r.data;
                } else if (r.command === CMD.PREPARE) {
                    const total = r.data.readUInt32LE(0);
                    const chunks = [];
                    let got = 0;
                    while (got < total) {
                        const p = await recv();
                        if (p.command === CMD.DATA) { chunks.push(p.data); got += p.data.length; }
                        else if (p.command === CMD.ACK_OK) break;
                    }
                    payload = Buffer.concat(chunks).subarray(0, total);
                    await send(CMD.FREE);
                }
                await send(CMD.ENABLE);
                await send(CMD.EXIT).catch(() => {});
                sock.end();
                resolve({ ok: true, serial_number: serial, punches: parseAttLog(payload) });
            } catch (err) {
                sock.destroy();
                reject(err);
            }
        });
    });
}

const server = http.createServer(async (req, res) => {
    res.setHeader('Access-Control-Allow-Origin', '*');
    res.setHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
    res.setHeader('Access-Control-Allow-Headers', 'Content-Type');
    if (req.method === 'OPTIONS') { res.writeHead(204); return res.end(); }
    if (req.method === 'GET' && req.url === '/health') {
        res.writeHead(200, { 'Content-Type': 'application/json' });
        return res.end(JSON.stringify({ ok: true, service: 'hazri-zkteco-bridge' }));
    }
    if (req.method === 'POST' && (req.url === '/test' || req.url === '/pull')) {
        let body = '';
        for await (const c of req) body += c;
        try {
            const params = JSON.parse(body || '{}');
            const out = await queryTcp({ ...params, mode: req.url === '/test' ? 'test' : 'pull' });
            res.writeHead(200, { 'Content-Type': 'application/json' });
            return res.end(JSON.stringify(out));
        } catch (err) {
            res.writeHead(422, { 'Content-Type': 'application/json' });
            return res.end(JSON.stringify({ ok: false, message: err.message }));
        }
    }
    res.writeHead(404);
    res.end();
});

server.listen(PORT, '127.0.0.1', () => {
    console.log(`Hazri ZKTeco Ethernet Bridge listening on http://127.0.0.1:${PORT}`);
    console.log('Keep this window open while pulling attendance from hr.tahafaisal.me');
});
JS;
    }

    /**
     * @return array<string, mixed>
     */
    private function validateDevice(Request $request): array
    {
        $branchIds = $request->user()->visibleBranchIds();

        return $request->validateWithBag('device', [
            'branch_id' => ['required', 'integer', Rule::in($branchIds)],
            'name' => ['required', 'string', 'max:255'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'ip_address' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9.\-:]+$/'],
            'port' => ['required', 'integer', 'min:1', 'max:65535'],
            'protocol' => ['required', Rule::in(['tcp', 'udp'])],
            'comm_key' => ['nullable', 'string', 'max:32'],
            'connection_mode' => ['required', Rule::in(['bridge', 'direct'])],
            'default_shift_id' => ['nullable', 'integer', 'exists:shifts,id'],
            'auto_create_attendance' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }

    private function authorizeDevice(Request $request, BiometricDevice $device): void
    {
        abort_unless(in_array($device->branch_id, $request->user()->visibleBranchIds(), true), 404);
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function audit(Request $request, string $event, BiometricDevice $device, array $properties = []): void
    {
        AuditLog::query()->create([
            'actor_id' => $request->user()->id,
            'event' => $event,
            'subject_type' => BiometricDevice::class,
            'subject_id' => $device->id,
            'properties' => $properties,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
