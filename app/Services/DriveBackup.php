<?php

namespace App\Services;

use App\Models\AppSetting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use SplFileInfo;
use Throwable;
use ZipArchive;

/**
 * A copy of everything away from the server: the newest nightly database backup plus uploaded files, in a zip locked
 * with a password (AES-256). Once a week it goes to the owner's Google Drive, through a small script they add there, so
 * this server never holds a key to their Google account. Set up in the admin area, under Backups.
 */
class DriveBackup
{
    /** Google Apps Script accepts 50 MB a request, and base64 adds a third. */
    public const MAX_BYTES = 35 * 1024 * 1024;

    public const KEEP = 12;

    public function connected(): bool
    {
        return filled(AppSetting::read('drive_url'));
    }

    public function sentAt(): ?Carbon
    {
        return ($at = AppSetting::read('drive_sent_at')) ? Carbon::parse($at) : null;
    }

    public function error(): ?string
    {
        return AppSetting::read('drive_error');
    }

    public function folder(): ?string
    {
        return AppSetting::read('drive_folder');
    }

    /** A week since the last one. A failed week is tried again the next night. */
    public function due(): bool
    {
        return $this->connected() && ! $this->sentAt()?->gt(now()->subDays(7)->addHours(2));
    }

    /** Opens the zip. Made once, so older copies keep opening with it. */
    public function password(): string
    {
        return $this->once('backup_password', fn () => implode('-', str_split(Str::random(20), 5)));
    }

    /** What the owner pastes into script.google.com. The secret keeps anyone else from adding files. */
    public function script(): string
    {
        return strtr(File::get(resource_path('google/drive-backup.js')), [
            '__SECRET__' => $this->once('drive_secret', fn () => Str::random(48)),
            '__FOLDER__' => 'InvoLeaf backups ('.parse_url((string) config('app.url'), PHP_URL_HOST).')',
            '__KEEP__' => (string) self::KEEP,
        ]);
    }

    /** Sends a copy to this script first, and keeps the link only if it arrived. */
    public function connect(string $url): void
    {
        $this->deliver($url);
        AppSetting::write('drive_url', $url);
    }

    public function disconnect(): void
    {
        AppSetting::whereIn('key', ['drive_url', 'drive_sent_at', 'drive_error', 'drive_folder'])->delete();
    }

    public function send(): void
    {
        try {
            $this->deliver((string) AppSetting::read('drive_url'));
        } catch (Throwable $e) {
            AppSetting::write('drive_error', $e->getMessage());
            throw $e;
        }
    }

    public function newest(): ?SplFileInfo
    {
        $dir = (string) config('backup.path');

        return collect(File::isDirectory($dir) ? File::files($dir) : [])
            ->filter(fn ($f) => str_ends_with($f->getFilename(), '.gz'))->sortByDesc(fn ($f) => $f->getMTime())->first();
    }

    public function filename(): string
    {
        return 'involeaf-'.now()->format('Y-m-d-His').'.zip';
    }

    /** Builds the locked zip and returns its path. The caller deletes it. */
    public function zip(bool $withFiles = true): string
    {
        $database = $this->newest();
        if (! $database || $database->getMTime() < now()->subDay()->timestamp) {
            Artisan::call('db:backup');
            $database = $this->newest();
        }
        if (! $database || $database->getMTime() < now()->subDay()->timestamp) {
            throw new RuntimeException('There is no database backup from the last day to send.');
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'involeaf');
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('The zip file couldn’t be made.');
        }
        $zip->setPassword($this->password());
        $this->add($zip, $database->getPathname(), 'database/'.$database->getFilename());
        if ($withFiles) {
            foreach (['private', 'public'] as $dir) {
                $root = storage_path("app/{$dir}");
                foreach (File::isDirectory($root) ? File::allFiles($root) : [] as $file) {
                    $this->add($zip, $file->getPathname(), "files/{$dir}/".$file->getRelativePathname());
                }
            }
        }
        if (! $zip->close()) {
            File::delete($path);
            throw new RuntimeException('The zip file couldn’t be made.');
        }

        return $path;
    }

    private function add(ZipArchive $zip, string $path, string $name): void
    {
        if (! $zip->addFile($path, $name) || ! $zip->setEncryptionName($name, ZipArchive::EM_AES_256)) {
            throw new RuntimeException("Couldn’t add {$name} to the zip file.");
        }
    }

    private function deliver(string $url): void
    {
        $path = $this->zip();
        try {
            if (filesize($path) > self::MAX_BYTES) {
                // The database matters most: send that, and say the files need another way
                File::delete($path);
                $path = $this->zip(withFiles: false);
                if (filesize($path) > self::MAX_BYTES) {
                    throw new RuntimeException('The backup is now too big to send to Google Drive this way.');
                }
                report(new RuntimeException('Uploaded files are too big for the weekly copy to Google Drive, so only the database was sent.'));
            }
            $response = Http::timeout(120)->connectTimeout(15)->acceptJson()->post($url, [
                'secret' => AppSetting::read('drive_secret'),
                'name' => $this->filename(),
                'data' => base64_encode((string) file_get_contents($path)),
            ]);
        } catch (ConnectionException) {
            // Its own message holds the script's private link
            throw new RuntimeException('Google didn’t answer. Try again in a minute.');
        } finally {
            File::delete($path);
        }

        if ($response->json('ok') !== true) {
            throw new RuntimeException(match (true) {
                $response->json('error') === 'secret' => 'The script in Google is an older copy. Paste the script again and deploy a new version.',
                filled($response->json('error')) => 'Google Drive said: '.Str::limit((string) $response->json('error'), 200),
                default => 'Google didn’t accept the copy. Check that “Who has access” is set to Anyone, and that you copied the web app link.',
            });
        }

        $folder = (string) $response->json('folder');
        AppSetting::write('drive_sent_at', now()->toIso8601String());
        AppSetting::write('drive_error', null);
        AppSetting::write('drive_folder', str_starts_with($folder, 'https://drive.google.com/') ? $folder : null);
    }

    /** @param callable(): string $make */
    private function once(string $key, callable $make): string
    {
        if (! $value = AppSetting::read($key)) {
            AppSetting::write($key, $value = $make());
        }

        return $value;
    }
}
