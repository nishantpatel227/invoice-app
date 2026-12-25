<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * A nightly copy of the database (#162), gzipped into storage/app/backups and kept for BACKUP_KEEP_DAYS (14).
 * MySQL/MariaDB through mysqldump, SQLite by copying the file. A failure is reported, so ALERT_EMAIL hears of it.
 * This guards against mistakes and bad data; a copy on another machine is still needed against losing the server.
 */
class BackupDatabase extends Command
{
    protected $signature = 'db:backup {--connection= : Database connection (default: the app’s)}';

    protected $description = 'Save a gzipped copy of the database to storage/app/backups and remove old ones';

    public function handle(): int
    {
        $name = $this->option('connection') ?: config('database.default');
        $db = config("database.connections.{$name}");
        $dir = config('backup.path', storage_path('app/backups'));
        File::ensureDirectoryExists($dir, 0700);
        $file = $dir.'/'.$name.'-'.now()->format('Y-m-d-His').'.'.($db['driver'] === 'sqlite' ? 'sqlite' : 'sql').'.gz';

        try {
            match ($db['driver'] ?? null) {
                'sqlite' => $this->sqlite($db, $file),
                'mysql', 'mariadb' => $this->mysql($db, $file),
                default => throw new RuntimeException("Backups don’t support the {$db['driver']} driver yet."),
            };
        } catch (Throwable $e) {
            File::delete($file);
            report(new RuntimeException('Database backup failed: '.$e->getMessage(), previous: $e));
            $this->error('Backup failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $removed = $this->prune($dir, (int) config('backup.keep_days', 14));
        $this->info('Saved '.basename($file).' ('.number_format(filesize($file) / 1024, 1).' KB)'.($removed ? ", removed {$removed} older" : '').'.');

        return self::SUCCESS;
    }

    private function sqlite(array $db, string $file): void
    {
        $path = $db['database'];
        if ($path === ':memory:' || ! is_file($path)) {
            throw new RuntimeException('There is no SQLite file to copy.');
        }
        // VACUUM INTO gives a consistent copy even while the app writes
        $copy = $file.'.tmp';
        $pdo = new \PDO('sqlite:'.$path);
        $pdo->exec('VACUUM INTO '.$pdo->quote($copy));
        $this->gzip(fopen($copy, 'rb'), $file);
        File::delete($copy);
    }

    private function mysql(array $db, string $file): void
    {
        $process = new Process(
            ['mysqldump', '--single-transaction', '--quick', '--no-tablespaces', '--routines', '--host='.$db['host'], '--port='.$db['port'], '--user='.$db['username'], $db['database']],
            env: ['MYSQL_PWD' => (string) $db['password']], // not on the command line, where other users could see it
            timeout: 600,
        );
        $gz = gzopen($file, 'wb6');
        $process->run(function ($type, $buffer) use ($gz) {
            if ($type === Process::OUT) {
                gzwrite($gz, $buffer);
            }
        });
        gzclose($gz);
        if (! $process->isSuccessful()) {
            throw new RuntimeException(trim($process->getErrorOutput()) ?: 'mysqldump exited with '.$process->getExitCode());
        }
    }

    /** @param resource $in */
    private function gzip($in, string $file): void
    {
        $gz = gzopen($file, 'wb6');
        while (! feof($in)) {
            gzwrite($gz, fread($in, 1 << 20));
        }
        fclose($in);
        gzclose($gz);
    }

    private function prune(string $dir, int $days): int
    {
        $old = collect(File::files($dir))
            ->filter(fn ($f) => str_ends_with($f->getFilename(), '.gz') && $f->getMTime() < now()->subDays($days)->timestamp);
        $old->each(fn ($f) => File::delete($f->getPathname()));

        return $old->count();
    }
}
