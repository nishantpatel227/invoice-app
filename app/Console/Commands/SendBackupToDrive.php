<?php

namespace App\Console\Commands;

use App\Services\DriveBackup;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

/** The weekly copy in the owner's Google Drive. Runs every night, sends when a week has passed; a failure is reported to ALERT_EMAIL. */
class SendBackupToDrive extends Command
{
    protected $signature = 'backup:drive {--now : Send one even if the last is less than a week old}';

    protected $description = 'Send the weekly backup copy to Google Drive';

    public function handle(DriveBackup $drive): int
    {
        if (! $drive->connected()) {
            $this->info('Google Drive isn’t connected yet (Admin, Backups).');

            return self::SUCCESS;
        }
        if (! $this->option('now') && ! $drive->due()) {
            $this->info('This week’s copy is already in Google Drive.');

            return self::SUCCESS;
        }

        try {
            $drive->send();
        } catch (Throwable $e) {
            // Without the original exception: a connection error can carry the private link of the script
            report(new RuntimeException('The weekly backup to Google Drive failed. See Admin, Backups.'));
            $this->error('The copy wasn’t sent. See Admin, Backups.');

            return self::FAILURE;
        }
        $this->info('Sent to Google Drive.');

        return self::SUCCESS;
    }
}
