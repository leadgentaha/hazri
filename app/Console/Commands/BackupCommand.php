<?php

namespace App\Console\Commands;

use App\Support\DatabaseBackup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;
use ZipArchive;

class BackupCommand extends Command
{
    protected $signature = 'hazri:backup {--no-files : Back up the database only}';

    protected $description = 'Back up the database and private uploads into private storage, keeping the newest sets';

    public function handle(): int
    {
        $root = rtrim((string) config('hazri.backup.path'), '/');
        $set = $root.'/hazri-'.now()->format('Ymd-His');
        File::ensureDirectoryExists($set, 0700);

        try {
            $result = (new DatabaseBackup)->dumpTo($set.'/database.sql.gz');
            $this->info("Database: {$result['tables']} tables, {$result['rows']} rows.");

            if (! $this->option('no-files')) {
                $this->backupFiles($set.'/private-files.zip', $root);
            }
        } catch (Throwable $exception) {
            File::deleteDirectory($set);
            report($exception);
            rescue(fn () => Cache::forever('hazri:backup:last_failure', ['at' => now()->toIso8601String(), 'message' => $exception->getMessage()]), report: false);
            $this->error('Backup failed: '.$exception->getMessage());

            return self::FAILURE;
        }

        foreach (File::files($set) as $file) {
            @chmod($file->getPathname(), 0600);
        }
        Cache::forever('hazri:backup:last_success', ['at' => now()->toIso8601String(), 'path' => $set]);
        $this->info("Saved to {$set}");
        $this->prune($root);

        return self::SUCCESS;
    }

    private function backupFiles(string $zipPath, string $backupRoot): void
    {
        $source = storage_path('app/private');
        if (! is_dir($source)) {
            return;
        }
        if (! class_exists(ZipArchive::class)) {
            $this->warn('PHP zip extension missing: private uploads were not backed up. Copy storage/app/private manually.');

            return;
        }

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException("Cannot create {$zipPath}.");
        }
        $count = 0;
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = $file->getPathname();
            // Never put earlier backups inside a new one.
            if (! $file->isFile() || str_starts_with($path, $backupRoot.'/')) {
                continue;
            }
            $zip->addFile($path, ltrim(substr($path, strlen($source)), '/'));
            $count++;
        }
        $zip->close();
        $this->info("Private files: {$count}.");
    }

    private function prune(string $root): void
    {
        $keep = max(1, (int) config('hazri.backup.keep'));
        $sets = collect(File::directories($root))
            ->filter(fn (string $dir) => preg_match('/\/hazri-\d{8}-\d{6}$/', $dir))
            ->sort()->values();
        foreach ($sets->slice(0, max(0, $sets->count() - $keep)) as $old) {
            File::deleteDirectory($old);
            $this->line('Removed old backup '.basename($old));
        }
    }
}
