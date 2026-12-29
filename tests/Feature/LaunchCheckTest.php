<?php

use App\Models\AppSetting;
use App\Support\BackgroundHealth;
use Illuminate\Support\Facades\File;

// php artisan launch:check (#163)

it('lists what is missing and fails', function () {
    config(['app.debug' => true, 'services.stripe.secret' => 'sk_test_123', 'app.alert_email' => null]);

    $this->artisan('launch:check')
        ->expectsOutputToContain('✗ Debug off')
        ->expectsOutputToContain('Stripe live key · a test key')
        ->expectsOutputToContain('✗ Server errors emailed')
        ->assertFailed();
});

it('passes when production is set up', function () {
    $dir = sys_get_temp_dir().'/involeaf-launch-'.uniqid();
    File::ensureDirectoryExists($dir);
    touch($dir.'/app-today.sql.gz');
    app()->detectEnvironment(fn () => 'production');
    config([
        'app.debug' => false, 'app.url' => 'https://involeaf.com', 'session.secure' => true, 'logging.default' => 'daily',
        'mail.default' => 'smtp', 'mail.from.address' => 'hello@involeaf.com', 'queue.default' => 'database', 'app.alert_email' => 'ops@example.com',
        'app.legal_name' => 'Example Ltd.', 'app.contact_email' => 'support@involeaf.com',
        'services.stripe.secret' => 'sk_live_123', 'services.stripe.webhook_secret' => 'whsec_1',
        'services.stripe.prices.monthly' => 'price_1', 'services.stripe.prices.yearly' => 'price_2',
        'backup.path' => $dir,
    ]);
    BackgroundHealth::beat();
    AppSetting::write('drive_sent_at', now()->subDays(8)->toIso8601String());

    $this->artisan('launch:check')->expectsOutputToContain('Ready.')->assertSuccessful();
    File::deleteDirectory($dir);
});
