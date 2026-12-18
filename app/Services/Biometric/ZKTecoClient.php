<?php

namespace App\Services\Biometric;

use Carbon\CarbonImmutable;
use RuntimeException;

/**
 * Pure PHP client for ZKTeco standalone attendance terminals (TCP/UDP port 4370).
 */
class ZKTecoClient
{
    private const CMD_CONNECT = 1000;

    private const CMD_EXIT = 1001;

    private const CMD_ENABLE_DEVICE = 1002;

    private const CMD_DISABLE_DEVICE = 1003;

    private const CMD_AUTH = 1102;

    private const CMD_ATTLOG_RRQ = 13;

    private const CMD_PREPARE_DATA = 1500;

    private const CMD_DATA = 1501;

    private const CMD_FREE_DATA = 1502;

    private const CMD_ACK_OK = 2000;

    private const CMD_ACK_UNAUTH = 2005;

    private const CMD_SERIAL_NUMBER = 11;

    private int $sessionId = 0;

    private int $replyId = 0;

    /** @var resource|null */
    private $socket = null;

    public function __construct(
        private readonly string $ip,
        private readonly int $port = 4370,
        private readonly string $protocol = 'tcp',
        private readonly int $commKey = 0,
        private readonly int $timeoutSeconds = 4,
    ) {}

    /**
     * Connect, read serial number (if supported), and disconnect.
     *
     * @return array{ok: bool, serial_number: ?string, message: string}
     */
    public function testConnection(): array
    {
        try {
            $this->connect();
            $serial = $this->readSerialNumber();
            $this->disconnect();

            return [
                'ok' => true,
                'serial_number' => $serial,
                'message' => $serial ? "Connected (SN: {$serial})." : 'Connected to ZKTeco device.',
            ];
        } catch (\Throwable $e) {
            $this->closeSocket();

            return [
                'ok' => false,
                'serial_number' => null,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Pull all attendance punch records currently stored on the device.
     *
     * @return list<array{device_user_id: string, punched_at: string, punch_state: int, verify_mode: int}>
     */
    public function pullAttendanceLogs(): array
    {
        $this->connect();
        try {
            $this->sendCommand(self::CMD_DISABLE_DEVICE);
            $raw = $this->readWithBuffer(self::CMD_ATTLOG_RRQ);
            $this->sendCommand(self::CMD_ENABLE_DEVICE);

            return $this->parseAttendancePayload($raw);
        } finally {
            $this->disconnect();
        }
    }

    private function connect(): void
    {
        $transport = strtolower($this->protocol) === 'udp' ? 'udp' : 'tcp';
        $address = "{$transport}://{$this->ip}:{$this->port}";
        $errno = 0;
        $errstr = '';

        $socket = @stream_socket_client($address, $errno, $errstr, $this->timeoutSeconds);
        if (! $socket) {
            throw new RuntimeException("Could not reach {$this->ip}:{$this->port} ({$errstr}).");
        }
        stream_set_timeout($socket, $this->timeoutSeconds);
        $this->socket = $socket;
        $this->sessionId = 0;
        $this->replyId = 65535;

        $reply = $this->sendCommand(self::CMD_CONNECT);
        if ($reply['command'] === self::CMD_ACK_UNAUTH) {
            $authPayload = $this->makeCommKey($this->commKey, $this->sessionId);
            $authReply = $this->sendCommand(self::CMD_AUTH, $authPayload);
            if ($authReply['command'] !== self::CMD_ACK_OK) {
                throw new RuntimeException('Device rejected the communication key (CommKey).');
            }
        } elseif ($reply['command'] !== self::CMD_ACK_OK) {
            throw new RuntimeException('Device refused connection (reply code '.$reply['command'].').');
        }
    }

    private function disconnect(): void
    {
        if ($this->socket) {
            try {
                $this->sendCommand(self::CMD_EXIT);
            } catch (\Throwable) {
                // Ignore errors on disconnect.
            }
            $this->closeSocket();
        }
    }

    private function closeSocket(): void
    {
        if (is_resource($this->socket)) {
            @fclose($this->socket);
        }
        $this->socket = null;
    }

    private function readSerialNumber(): ?string
    {
        try {
            $reply = $this->sendCommand(self::CMD_SERIAL_NUMBER, "~SerialNumber\x00");
            $text = trim(str_replace("\x00", '', $reply['data']));
            if (str_contains($text, '=')) {
                return trim(explode('=', $text, 2)[1]);
            }

            return $text !== '' ? $text : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array{command: int, checksum: int, session_id: int, reply_id: int, data: string}
     */
    private function sendCommand(int $command, string $data = ''): array
    {
        $this->replyId = ($this->replyId + 1) % 65536;
        $packet = $this->createHeader($command, $this->sessionId, $this->replyId, $data);

        if (strtolower($this->protocol) === 'tcp') {
            $tcpHeader = pack('vvV', 0x5050, 0x7D82, strlen($packet));
            fwrite($this->socket, $tcpHeader.$packet);
        } else {
            fwrite($this->socket, $packet);
        }

        $response = $this->readPacket();
        if ($command === self::CMD_CONNECT) {
            $this->sessionId = $response['session_id'];
        }

        return $response;
    }

    /**
     * @return array{command: int, checksum: int, session_id: int, reply_id: int, data: string}
     */
    private function readPacket(): array
    {
        if (strtolower($this->protocol) === 'tcp') {
            $prefix = $this->readExact(8);
            $meta = unpack('v2magic/Vlength', $prefix);
            $raw = $this->readExact((int) $meta['length']);
        } else {
            $raw = fread($this->socket, 65535);
            if ($raw === false || strlen($raw) < 8) {
                throw new RuntimeException('Timed out waiting for response from ZKTeco device.');
            }
        }

        $header = unpack('vcommand/vchecksum/vsession_id/vreply_id', substr($raw, 0, 8));

        return [
            'command' => (int) $header['command'],
            'checksum' => (int) $header['checksum'],
            'session_id' => (int) $header['session_id'],
            'reply_id' => (int) $header['reply_id'],
            'data' => substr($raw, 8),
        ];
    }

    private function readExact(int $length): string
    {
        $buf = '';
        while (strlen($buf) < $length) {
            $chunk = fread($this->socket, $length - strlen($buf));
            if ($chunk === false || $chunk === '') {
                throw new RuntimeException('Connection closed or timed out while reading from ZKTeco device.');
            }
            $buf .= $chunk;
        }

        return $buf;
    }

    private function readWithBuffer(int $command): string
    {
        $reply = $this->sendCommand($command);
        if ($reply['command'] === self::CMD_DATA) {
            return $reply['data'];
        }
        if ($reply['command'] !== self::CMD_PREPARE_DATA) {
            return '';
        }

        $sizeMeta = unpack('Vsize', substr($reply['data'], 0, 4));
        $totalSize = (int) $sizeMeta['size'];
        $buffer = '';

        while (strlen($buffer) < $totalSize) {
            $pkt = $this->readPacket();
            if ($pkt['command'] === self::CMD_DATA) {
                $buffer .= $pkt['data'];
            } elseif ($pkt['command'] === self::CMD_ACK_OK) {
                break;
            }
        }

        $this->sendCommand(self::CMD_FREE_DATA);

        return substr($buffer, 0, $totalSize);
    }

    private function createHeader(int $command, int $sessionId, int $replyId, string $data): string
    {
        $buf = pack('vvvv', $command, 0, $sessionId, $replyId).$data;
        $checksum = $this->calculateChecksum($buf);

        return pack('vvvv', $command, $checksum, $sessionId, $replyId).$data;
    }

    private function calculateChecksum(string $buf): int
    {
        $length = strlen($buf);
        $sum = 0;
        for ($i = 0; $i + 1 < $length; $i += 2) {
            $word = unpack('v', substr($buf, $i, 2))[1];
            $sum += $word;
        }
        if ($length % 2 === 1) {
            $sum += ord($buf[$length - 1]);
        }
        while ($sum > 0xFFFF) {
            $sum = ($sum & 0xFFFF) + ($sum >> 16);
        }

        return (~$sum) & 0xFFFF;
    }

    private function makeCommKey(int $key, int $sessionId, int $ticks = 50): string
    {
        $k = 0;
        for ($i = 0; $i < 32; $i++) {
            if (($key & (1 << $i)) !== 0) {
                $k = ($k << 1) | 1;
            } else {
                $k = $k << 1;
            }
        }
        $k += $sessionId;
        $bytes = pack('V', $k);
        $kBytes = [
            ord($bytes[0]) ^ ord('Z'),
            ord($bytes[1]) ^ ord('K'),
            ord($bytes[2]) ^ ord('S'),
            ord($bytes[3]) ^ ord('O'),
        ];
        $swap = pack('CCCC', $kBytes[2], $kBytes[3], $kBytes[0], $kBytes[1]);
        $t = $ticks & 0xFF;

        return pack('CCCC', ord($swap[0]) ^ $t, ord($swap[1]) ^ $t, $t, ord($swap[3]) ^ $t);
    }

    /**
     * @return list<array{device_user_id: string, punched_at: string, punch_state: int, verify_mode: int}>
     */
    public function parseAttendancePayload(string $payload): array
    {
        if (strlen($payload) < 4) {
            return [];
        }
        // First 4 bytes are record table size header on standard ZKTeco responses.
        $data = substr($payload, 4);
        $len = strlen($data);
        $records = [];

        if ($len >= 40 && $len % 40 === 0) {
            for ($offset = 0; $offset < $len; $offset += 40) {
                $row = substr($data, $offset, 40);
                $uid = trim(str_replace("\x00", '', substr($row, 2, 24)));
                $verify = ord($row[26]);
                $ts = unpack('Vts', substr($row, 27, 4))['ts'];
                $state = ord($row[31]);
                if ($uid !== '') {
                    $records[] = [
                        'device_user_id' => $uid,
                        'punched_at' => $this->decodeTimestamp((int) $ts),
                        'punch_state' => $state,
                        'verify_mode' => $verify,
                    ];
                }
            }
        } elseif ($len >= 16 && $len % 16 === 0) {
            for ($offset = 0; $offset < $len; $offset += 16) {
                $row = substr($data, $offset, 16);
                $uid = (string) unpack('vuid', substr($row, 0, 2))['uid'];
                $verify = ord($row[2]);
                $state = ord($row[3]);
                $ts = unpack('Vts', substr($row, 4, 4))['ts'];
                $records[] = [
                    'device_user_id' => $uid,
                    'punched_at' => $this->decodeTimestamp((int) $ts),
                    'punch_state' => $state,
                    'verify_mode' => $verify,
                ];
            }
        }

        return $records;
    }

    private function decodeTimestamp(int $t): string
    {
        $second = $t % 60;
        $t = intdiv($t, 60);
        $minute = $t % 60;
        $t = intdiv($t, 60);
        $hour = $t % 24;
        $t = intdiv($t, 24);
        $day = ($t % 31) + 1;
        $t = intdiv($t, 31);
        $month = ($t % 12) + 1;
        $year = intdiv($t, 12) + 2000;

        return CarbonImmutable::create($year, $month, $day, $hour, $minute, $second)->format('Y-m-d H:i:s');
    }
}
