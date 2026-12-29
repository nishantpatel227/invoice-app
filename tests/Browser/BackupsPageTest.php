<?php

use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Support\Facades\File;

// Admin, Backups, as the owner would use it.

beforeEach(function () {
    config(['admin.emails' => ['owner@example.test'], 'backup.path' => $this->dir = sys_get_temp_dir().'/involeaf-page-'.uniqid()]);
    mkdir($this->dir);
    file_put_contents($this->dir.'/mysql-2026.sql.gz', gzencode(str_repeat('x', 90000)));
    $admin = User::factory()->create(['email' => 'owner@example.test']);
    $admin->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);
});

afterEach(fn () => File::deleteDirectory($this->dir));

it('explains the set-up and refuses a wrong link', function (int $width, bool $dark) {
    $page = visit('/admin/backups');
    $page = ($dark ? $page->inDarkMode() : $page)->resize($width, 900);
    $page->assertSee('Not set up yet')
        ->fill('#b-url', 'https://example.com')
        ->click('@connect')
        ->assertSee('That isn’t the web app link')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors()
        ->screenshot(filename: "backups-setup-{$width}");
})->with([[1280, false], [768, false], [390, true], [320, false]]);

it('shows the last copy once connected', function (int $width) {
    foreach (['drive_url' => 'https://script.google.com/macros/s/x/exec', 'drive_sent_at' => now()->subDays(8)->toIso8601String(), 'drive_folder' => 'https://drive.google.com/drive/folders/x', 'drive_error' => 'Google didn’t answer. Try again in a minute.'] as $k => $v) {
        AppSetting::write($k, $v);
    }
    visit('/admin/backups')->resize($width, 900)
        ->assertSee('Sent every week')
        ->assertSee('The latest try didn’t work. Google didn’t answer.')
        ->assertDontSee('Copy script')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->screenshot(filename: "backups-on-{$width}")
        ->click('Stop weekly copies')
        ->assertSee('Stop weekly copies?')
        ->click('[role="alertdialog"] button:text-is("Stop")')
        ->assertSee('Not set up yet');
})->with([1280, 390]);
