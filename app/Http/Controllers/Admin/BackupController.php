<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAction;
use App\Services\DriveBackup;
use App\Support\BusinessDay;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use RuntimeException;

/** Copies of everything: nightly on the server, weekly in the owner's Google Drive, or downloaded by hand. */
class BackupController extends Controller
{
    public function __construct(private DriveBackup $drive) {}

    public function show()
    {
        $newest = $this->drive->newest();

        return Inertia::render('Admin/Backups', [
            'nightly' => $newest ? ['at' => $this->label(Carbon::createFromTimestamp($newest->getMTime())), 'size' => Number::fileSize($newest->getSize())] : null,
            'keepDays' => (int) config('backup.keep_days'),
            'drive' => [
                'connected' => $this->drive->connected(),
                'sentAt' => ($at = $this->drive->sentAt()) ? $this->label($at) : null,
                'error' => $this->drive->error(),
                'folder' => $this->drive->folder(),
                'keep' => DriveBackup::KEEP,
            ],
            'password' => $this->drive->password(),
            'script' => $this->drive->script(),
        ]);
    }

    public function connect(Request $request): RedirectResponse
    {
        // Only Google's own address: the server must not send a backup anywhere else
        $url = $request->validate(
            ['url' => ['required', 'string', 'max:500', 'regex:#^https://script\.google\.com/(a/macros/[a-z0-9.-]+|macros)/s/[A-Za-z0-9_-]+/exec$#D']],
            ['url.required' => 'Paste the web app link.', 'url.regex' => 'That isn’t the web app link. It starts with https://script.google.com and ends with /exec.'],
        )['url'];
        $this->attempt(fn () => $this->drive->connect($url));
        AdminAction::record($request->user(), $request->user(), 'Connected Google Drive for weekly backups');
        $this->toast('Connected. The first copy is in your Google Drive.');

        return back();
    }

    public function send(Request $request): RedirectResponse
    {
        abort_unless($this->drive->connected(), 404);
        $this->attempt(fn () => $this->drive->send());
        AdminAction::record($request->user(), $request->user(), 'Sent a backup to Google Drive');
        $this->toast('A new copy is in your Google Drive.');

        return back();
    }

    public function disconnect(Request $request): RedirectResponse
    {
        $this->drive->disconnect();
        AdminAction::record($request->user(), $request->user(), 'Stopped weekly backups to Google Drive');
        $this->toast('Weekly copies have stopped. Those already in Google Drive stay there.');

        return back();
    }

    public function download(Request $request)
    {
        $path = $this->drive->zip();
        AdminAction::record($request->user(), $request->user(), 'Downloaded a backup');

        return response()->download($path, $this->drive->filename())->deleteFileAfterSend();
    }

    private function attempt(callable $do): void
    {
        try {
            $do();
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['url' => $e->getMessage()]);
        }
    }

    private function label(Carbon $at): string
    {
        return $at->copy()->setTimezone(BusinessDay::zone())->format('M j, Y, g:i A');
    }
}
