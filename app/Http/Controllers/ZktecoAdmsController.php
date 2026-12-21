<?php

namespace App\Http\Controllers;

use App\Models\BiometricDevice;
use App\Models\User;
use App\Services\Biometric\BiometricSyncService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * ZKTeco ADMS / iClock Cloud Push receiver.
 *
 * Allows ZKTeco terminals (K40/K50/uFace/SpeedFace/iClock) to push punches
 * directly to https://hr.tahafaisal.me/iclock/cdata without any PC bridge or
 * router port forwarding.
 */
class ZktecoAdmsController extends Controller
{
    public function cdata(Request $request, BiometricSyncService $sync): Response
    {
        $sn = trim((string) $request->query('SN', ''));
        $device = $this->findDevice($sn);
        if (! $device) {
            return response('UNKNOWN DEVICE', 404, ['Content-Type' => 'text/plain']);
        }

        if ($request->isMethod('GET')) {
            $body = implode("\n", [
                "GET OPTION FROM: {$device->serial_number}",
                'Stamp=0',
                'OpStamp=0',
                'PhotoStamp=0',
                'ErrorDelay=60',
                'Delay=30',
                'TransTimes=00:00;14:05',
                'TransInterval=1',
                "TransFlag=TransData AttLog\tOpLog",
                'Realtime=1',
                'Encrypt=0',
                '',
            ]);

            return response($body, 200, ['Content-Type' => 'text/plain']);
        }

        $table = strtoupper((string) $request->query('table', ''));
        if ($table !== 'ATTLOG') {
            return response('OK', 200, ['Content-Type' => 'text/plain']);
        }

        $punches = $this->parseAdmsAttLog((string) $request->getContent());
        if ($punches === []) {
            return response('OK: 0', 200, ['Content-Type' => 'text/plain']);
        }

        $actorId = $device->created_by ?: (User::query()->orderBy('id')->value('id') ?? 1);
        $summary = $sync->ingest($device, $punches, (int) $actorId, $request->ip());

        return response('OK: '.$summary['received'], 200, ['Content-Type' => 'text/plain']);
    }

    public function getrequest(Request $request): Response
    {
        $sn = trim((string) $request->query('SN', ''));
        if (! $this->findDevice($sn)) {
            return response('UNKNOWN DEVICE', 404, ['Content-Type' => 'text/plain']);
        }

        return response('OK', 200, ['Content-Type' => 'text/plain']);
    }

    public function devicecmd(Request $request): Response
    {
        $sn = trim((string) $request->query('SN', ''));
        if (! $this->findDevice($sn)) {
            return response('UNKNOWN DEVICE', 404, ['Content-Type' => 'text/plain']);
        }

        return response('OK', 200, ['Content-Type' => 'text/plain']);
    }

    private function findDevice(string $sn): ?BiometricDevice
    {
        if ($sn === '') {
            return null;
        }

        return BiometricDevice::query()
            ->where('is_active', true)
            ->where('serial_number', $sn)
            ->first();
    }

    /**
     * @return list<array{device_user_id: string, punched_at: string, punch_state: int, verify_mode: int}>
     */
    private function parseAdmsAttLog(string $raw): array
    {
        $punches = [];
        foreach (preg_split('/\r\n|\r|\n/', trim($raw)) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            $parts = explode("\t", $line);
            if (count($parts) < 2) {
                continue;
            }

            $uid = trim($parts[0]);
            $timestamp = trim($parts[1]);
            if ($uid === '' || $timestamp === '') {
                continue;
            }

            try {
                $parsedAt = CarbonImmutable::parse($timestamp)->format('Y-m-d H:i:s');
            } catch (\Throwable) {
                continue;
            }

            $punches[] = [
                'device_user_id' => $uid,
                'punched_at' => $parsedAt,
                'punch_state' => (int) ($parts[2] ?? 0),
                'verify_mode' => (int) ($parts[3] ?? 1),
            ];
        }

        return $punches;
    }
}
