<?php

namespace App\Console\Commands;

use App\Services\ReceiptImageService;
use App\Support\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Daily backup of the database and the receipt photos (spec section 10).
 *
 *   database/warehouse-YYYYmmdd-HHMMSS.sql.gz   full MySQL dump, compressed; the newest N days are kept
 *   receipts/...                                 mirror of storage/app/private/receipts
 *
 * Receipt photos never change once saved (a Retake writes a new file), so the mirror only copies
 * files it does not have yet. That keeps the nightly backup small even with years of photos.
 * Files deleted from the app (e.g. a deleted draft) stay in the mirror, which is the safe side.
 *
 * Runs every night from the scheduler (routes/console.php); can also be run by hand:
 *   php artisan warehouse:backup
 */
class BackupCommand extends Command
{
    protected $signature = 'warehouse:backup';

    protected $description = 'Back up the database (compressed dump) and receipt photos';

    public function handle(): int
    {
        $root = rtrim(config('backup.path'), '/\\');
        $stamp = now(config('app.display_timezone'))->format('Ymd-His');

        try {
            $dump = $this->dumpDatabase("$root/database", $stamp);
            $copied = $this->mirrorReceipts("$root/receipts");
            $removed = $this->removeOldDumps("$root/database");
        } catch (Throwable $e) {
            Log::error('Backup failed: '.$e->getMessage());
            $this->error('Backup FAILED: '.$e->getMessage());

            return self::FAILURE;
        }

        AuditLogger::record('backup_made', null, null, [
            'file' => basename($dump), 'size_kb' => (int) round(filesize($dump) / 1024),
            'new_photos' => $copied, 'old_dumps_removed' => $removed,
        ]);
        $this->info("Backup OK: {$dump} (".round(filesize($dump) / 1024)." KB), {$copied} new photo(s) copied, {$removed} old dump(s) removed.");

        return self::SUCCESS;
    }

    private function dumpDatabase(string $dir, string $stamp): string
    {
        File::ensureDirectoryExists($dir);
        $db = config('database.connections.mysql');
        $sql = "$dir/warehouse-$stamp.sql";
        $gz = "$sql.gz";

        $process = new Process([
            config('backup.mysqldump'),
            '--host='.$db['host'], '--port='.$db['port'], '--user='.$db['username'],
            '--single-transaction', '--routines', '--default-character-set=utf8mb4',
            '--result-file='.$sql,
            $db['database'],
        ], null, ['MYSQL_PWD' => (string) $db['password']], null, 600);   // password via env, not the command line
        $process->run();

        if (! $process->isSuccessful() || ! is_file($sql) || filesize($sql) === 0) {
            @unlink($sql);
            throw new \RuntimeException('mysqldump failed: '.trim($process->getErrorOutput() ?: $process->getOutput()));
        }

        // Compress (dumps shrink to about a tenth).
        $in = fopen($sql, 'rb');
        $out = gzopen($gz, 'wb6');
        while (! feof($in)) {
            gzwrite($out, fread($in, 1024 * 512));
        }
        fclose($in);
        gzclose($out);
        unlink($sql);

        return $gz;
    }

    private function mirrorReceipts(string $target): int
    {
        $disk = Storage::disk(ReceiptImageService::DISK);
        $copied = 0;
        foreach ($disk->allFiles('receipts') as $file) {
            $dest = $target.'/'.substr($file, strlen('receipts/'));
            if (! is_file($dest)) {
                File::ensureDirectoryExists(dirname($dest));
                File::copy($disk->path($file), $dest);
                $copied++;
            }
        }

        return $copied;
    }

    private function removeOldDumps(string $dir): int
    {
        $dumps = collect(File::glob("$dir/warehouse-*.sql.gz"))->sort()->values();
        $old = $dumps->slice(0, max(0, $dumps->count() - config('backup.keep_days')));
        $old->each(fn ($f) => File::delete($f));

        return $old->count();
    }
}
