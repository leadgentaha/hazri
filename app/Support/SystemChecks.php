<?php

namespace App\Support;

use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\TestAdminSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Production readiness checks, shared by the System status page (run in the
 * web server's PHP) and `php artisan hazri:preflight` (run in the CLI PHP).
 */
class SystemChecks
{
    public const EXTENSIONS = ['ctype', 'dom', 'fileinfo', 'filter', 'gd', 'mbstring', 'openssl', 'pdo', 'pdo_mysql', 'session', 'tokenizer', 'xml', 'zip'];

    /**
     * @return list<array{group: string, label: string, status: 'ok'|'warn'|'fail', detail: string}>
     */
    public function run(): array
    {
        $checks = [];
        $add = function (string $group, string $label, string $status, string $detail) use (&$checks): void {
            $checks[] = compact('group', 'label', 'status', 'detail');
        };
        $production = app()->environment('production');

        $add('PHP', 'Version', version_compare(PHP_VERSION, '8.4.1', '>=') ? 'ok' : 'fail', PHP_VERSION.' ('.PHP_SAPI.'); this release needs 8.4.1 or newer');
        foreach (self::EXTENSIONS as $extension) {
            $optional = in_array($extension, ['gd', 'zip'], true);
            $add('PHP', "Extension {$extension}", extension_loaded($extension) ? 'ok' : ($optional ? 'warn' : 'fail'),
                extension_loaded($extension) ? 'Loaded' : ($extension === 'zip' ? 'Missing: backups cannot include uploaded files' : ($extension === 'gd' ? 'Missing: images in PDFs may fail' : 'Missing')));
        }

        $add('Application', 'Environment', $production ? 'ok' : 'warn', (string) app()->environment());
        $add('Application', 'Debug mode', config('app.debug') ? ($production ? 'fail' : 'warn') : 'ok', config('app.debug') ? 'On: error pages show internal details' : 'Off');
        $add('Application', 'Encryption key', config('app.key') ? 'ok' : 'fail', config('app.key') ? 'Set (keep a protected copy; encrypted fields need it)' : 'Missing');
        $url = (string) config('app.url');
        $add('Application', 'Site address', str_starts_with($url, 'https://') ? 'ok' : ($production ? 'fail' : 'warn'), $url);
        $add('Application', 'HTTPS redirect', config('app.force_https') ? 'ok' : ($production ? 'warn' : 'ok'), config('app.force_https') ? 'On' : 'Off (turn on once HTTPS works)');
        $add('Application', 'Secure session cookie', config('session.secure') ? 'ok' : ($production ? 'fail' : 'warn'), config('session.secure') ? 'On' : 'Off: set SESSION_SECURE_COOKIE=true');
        $logLevel = (string) config('logging.channels.single.level', 'debug');
        $add('Application', 'Log level', $logLevel === 'debug' && $production ? 'warn' : 'ok', $logLevel === 'debug' ? 'debug (use warning or error in production)' : $logLevel);

        try {
            $version = DB::connection()->getDriverName() === 'sqlite'
                ? 'SQLite '.DB::selectOne('select sqlite_version() as v')->v
                : DB::selectOne('select version() as v')->v;
            $add('Database', 'Connection', 'ok', DB::connection()->getDriverName().' · '.$version);
        } catch (Throwable $exception) {
            $add('Database', 'Connection', 'fail', $exception->getMessage());
        }
        try {
            $testAdmin = User::query()->where('email', TestAdminSeeder::EMAIL)->exists();
            $add('Database', 'Test login removed', $testAdmin && $production ? 'fail' : ($testAdmin ? 'warn' : 'ok'),
                $testAdmin ? TestAdminSeeder::EMAIL.' exists: delete or deactivate it before real use' : 'Not present');
        } catch (Throwable) {
            // Reported by the connection check.
        }

        $mailer = (string) config('mail.default');
        $add('Mail', 'Mailer', in_array($mailer, ['log', 'array'], true) ? ($production ? 'fail' : 'warn') : 'ok',
            in_array($mailer, ['log', 'array'], true) ? "{$mailer}: emails (password setup links) are not delivered" : $mailer.' via '.config("mail.mailers.{$mailer}.host", 'n/a'));

        foreach (['Private storage' => storage_path('app/private'), 'Logs' => storage_path('logs'), 'Backups' => (string) config('hazri.backup.path')] as $label => $path) {
            $writable = is_dir($path) ? is_writable($path) : is_writable(dirname($path));
            $add('Storage', $label, $writable ? 'ok' : 'fail', $writable ? 'Writable' : "Not writable: {$path}");
        }

        $backup = Cache::get('hazri:backup:last_success');
        $failure = Cache::get('hazri:backup:last_failure');
        $backupAge = $backup ? CarbonImmutable::parse($backup['at']) : null;
        $add('Operations', 'Last backup', $backupAge && $backupAge->gt(now()->subDays(2)) ? 'ok' : ($production ? 'fail' : 'warn'),
            $backupAge ? $backupAge->diffForHumans().' · '.basename($backup['path']) : 'Never ran: run php artisan hazri:backup');
        if ($failure && (! $backupAge || CarbonImmutable::parse($failure['at'])->gt($backupAge))) {
            $add('Operations', 'Last backup failure', 'fail', CarbonImmutable::parse($failure['at'])->diffForHumans().': '.$failure['message']);
        }
        $heartbeat = Cache::get('hazri:scheduler:last_run');
        $add('Operations', 'Scheduler (cron)', $heartbeat && CarbonImmutable::parse($heartbeat)->gt(now()->subMinutes(15)) ? 'ok' : ($production ? 'fail' : 'warn'),
            $heartbeat ? 'Last ran '.CarbonImmutable::parse($heartbeat)->diffForHumans() : 'Not running: add the cron entry for schedule:run');
        try {
            $failedJobs = DB::table('failed_jobs')->count();
            $add('Operations', 'Failed jobs', $failedJobs === 0 ? 'ok' : 'warn', (string) $failedJobs);
        } catch (Throwable) {
            // Table missing before migrations; reported by the database checks.
        }

        return $checks;
    }
}
