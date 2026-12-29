<?php

use App\Models\AdminAction;
use App\Models\AppSetting;
use App\Models\User;
use App\Services\DriveBackup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

// The weekly copy in the owner's Google Drive, and Admin, Backups.

uses(RefreshDatabase::class);

const DRIVE_URL = 'https://script.google.com/macros/s/AKfy_test-1/exec';

beforeEach(function () {
    Http::preventStrayRequests();
    $this->dir = sys_get_temp_dir().'/involeaf-drive-test-'.uniqid();
    File::ensureDirectoryExists($this->dir);
    File::put($this->dir.'/mysql-2026.sql.gz', gzencode('INVOICES'));
    config(['backup.path' => $this->dir, 'admin.emails' => ['owner@example.test']]);
    $this->admin = User::factory()->create(['email' => 'owner@example.test']);
    $this->admin->forceFill(['two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()])->save();
    $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()]);
});

afterEach(fn () => File::deleteDirectory($this->dir));

function driveSays(array|string $body = ['ok' => true, 'folder' => 'https://drive.google.com/drive/folders/abc']): void
{
    Http::fake(['script.google.com/*' => Http::response($body)]);
}

it('keeps the page and the download from everyone else, and asks for the password', function () {
    foreach (['/admin/backups', '/admin/backups/download'] as $url) {
        $this->withSession(['auth.password_confirmed_at' => 0])->get($url)->assertRedirect(route('password.confirm'));
        $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
        $this->actingAs($this->admin);
    }
});

it('connects by sending a locked copy that opens with the password shown', function () {
    driveSays();
    $this->get('/admin/backups')->assertOk()->assertInertia(fn ($p) => $p->component('Admin/Backups')
        ->where('drive.connected', false)->where('nightly.size', fn ($s) => str_contains($s, 'B'))
        ->where('script', fn ($s) => str_contains($s, (string) AppSetting::read('drive_secret')) && ! str_contains($s, '__')));

    $this->put('/admin/backups/drive', ['url' => DRIVE_URL])->assertSessionHasNoErrors();

    $sent = Http::recorded()[0][0];
    expect($sent['secret'])->toBe(AppSetting::read('drive_secret'))->and($sent['name'])->toMatch('/^involeaf-[\d-]+\.zip$/');
    File::put($file = $this->dir.'/copy.zip', base64_decode($sent['data']));
    $zip = new ZipArchive;
    $zip->open($file);
    expect($zip->getFromName('database/mysql-2026.sql.gz'))->toBeFalse();
    $zip->setPassword(app(DriveBackup::class)->password());
    expect(gzdecode($zip->getFromName('database/mysql-2026.sql.gz')))->toBe('INVOICES');

    $this->get('/admin/backups')->assertInertia(fn ($p) => $p->where('drive.connected', true)->where('drive.error', null)->where('drive.folder', 'https://drive.google.com/drive/folders/abc'));
    expect(AdminAction::first()->summary)->toBe('Connected Google Drive for weekly backups');
    // Secrets aren't readable in the database
    expect(DB::table('app_settings')->pluck('value')->implode(' '))->not->toContain('script.google.com')->not->toContain($sent['secret']);
});

it('sends only to Google', function (string $url) {
    Http::fake();
    $this->put('/admin/backups/drive', ['url' => $url])->assertSessionHasErrors('url');
    Http::assertNothingSent();
})->with(['', 'https://evil.test/macros/s/x/exec', 'https://script.google.com.evil.test/macros/s/x/exec', 'https://script.google.com/macros/s/x/dev']);

it('doesn’t connect when Google refuses, and says what to do', function () {
    driveSays('<html>Sign in</html>');
    $this->put('/admin/backups/drive', ['url' => DRIVE_URL])->assertSessionHasErrors(['url' => 'Google didn’t accept the copy. Check that “Who has access” is set to Anyone, and that you copied the web app link.']);
    expect(app(DriveBackup::class)->connected())->toBeFalse();
});

it('sends once a week, and tries a failed week again the next night', function () {
    Exceptions::fake();
    $this->artisan('backup:drive')->assertSuccessful(); // not connected: nothing to do
    driveSays();
    app(DriveBackup::class)->connect(DRIVE_URL);
    $this->travel(6)->days();
    $this->artisan('backup:drive')->assertSuccessful();
    Http::assertSentCount(1);

    $this->travel(1)->days();
    touch($this->dir.'/mysql-2026.sql.gz', now()->timestamp);
    Http::swap(new Factory);
    Http::fake(fn () => throw new ConnectionException('cURL error 28 for '.DRIVE_URL));
    $this->artisan('backup:drive')->assertFailed();
    Exceptions::assertReported(fn (RuntimeException $e) => ! str_contains($e->getMessage(), 'script.google.com'));
    expect(app(DriveBackup::class)->error())->toBe('Google didn’t answer. Try again in a minute.');

    $this->travel(1)->days();
    touch($this->dir.'/mysql-2026.sql.gz', now()->timestamp);
    Http::swap(new Factory);
    driveSays();
    $this->artisan('backup:drive')->assertSuccessful();
    Http::assertSentCount(1);
    expect(app(DriveBackup::class)->error())->toBeNull();
});

it('downloads a locked copy, and stops the weekly ones', function () {
    $this->get('/admin/backups/download')->assertOk()->assertDownload();
    driveSays();
    app(DriveBackup::class)->connect(DRIVE_URL);
    $password = app(DriveBackup::class)->password();
    $this->delete('/admin/backups/drive')->assertSessionHasNoErrors();
    expect(app(DriveBackup::class)->connected())->toBeFalse()->and(app(DriveBackup::class)->password())->toBe($password);
});

it('includes uploaded logos and receipts', function () {
    app()->useStoragePath($this->dir.'/storage');
    File::ensureDirectoryExists($this->dir.'/storage/app/public/logos/1');
    File::ensureDirectoryExists($this->dir.'/storage/app/private/receipts/1');
    File::put($this->dir.'/storage/app/public/logos/1/a.png', 'LOGO');
    File::put($this->dir.'/storage/app/private/receipts/1/b.pdf', 'RECEIPT');

    $zip = new ZipArchive;
    $zip->open($path = app(DriveBackup::class)->zip());
    expect($zip->getFromName('files/public/logos/1/a.png'))->toBeFalse();
    $zip->setPassword(app(DriveBackup::class)->password());
    expect($zip->getFromName('files/public/logos/1/a.png'))->toBe('LOGO')
        ->and($zip->getFromName('files/private/receipts/1/b.pdf'))->toBe('RECEIPT');
    $zip->close();
    File::delete($path);
});
