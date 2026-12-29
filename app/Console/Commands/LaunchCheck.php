<?php

namespace App\Console\Commands;

use App\Services\DriveBackup;
use App\Support\BackgroundHealth;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * What production still needs before (and after) launch (#163), one line each. Run it on the server:
 * php artisan launch:check. Exits non-zero while anything fails. Doesn't print secrets.
 */
class LaunchCheck extends Command
{
    protected $signature = 'launch:check';

    protected $description = 'List what this environment still needs to go live';

    public function handle(): int
    {
        $host = (string) parse_url((string) config('app.url'), PHP_URL_HOST);
        $from = (string) config('mail.from.address');
        $secret = (string) config('services.stripe.secret');
        $backup = collect(File::isDirectory(config('backup.path')) ? File::files(config('backup.path')) : [])->max(fn ($f) => $f->getMTime());

        $sent = app(DriveBackup::class)->sentAt();

        $checks = [
            'App' => [
                ['Production mode', app()->environment('production'), 'APP_ENV='.app()->environment()],
                ['Debug off', ! config('app.debug'), config('app.debug') ? 'APP_DEBUG=true shows code and settings to visitors' : 'off'],
                ['Address on https', str_starts_with((string) config('app.url'), 'https://') && ! in_array($host, ['localhost', '127.0.0.1'], true), (string) config('app.url')],
                ['App key set', filled(config('app.key')), filled(config('app.key')) ? 'set' : 'run php artisan key:generate'],
                ['Secure cookies', (bool) config('session.secure'), config('session.secure') ? 'on' : 'SESSION_SECURE_COOKIE=true'],
                ['Logs rotate', in_array(config('logging.default'), ['daily', 'stack'], true) && (config('logging.default') !== 'stack' || in_array('daily', config('logging.channels.stack.channels', []), true)), 'LOG_CHANNEL=daily (or LOG_STACK=daily) keeps 14 days'],
            ],
            'Email' => [
                ['Real mailer', ! in_array(config('mail.default'), ['log', 'array'], true), 'MAIL_MAILER='.config('mail.default')],
                ['Sending address on the site’s domain', $host !== '' && str_ends_with(strtolower($from), '@'.preg_replace('/^www\./', '', $host)), $from ?: 'MAIL_FROM_ADDRESS is empty'],
                ['Queued, not sent during the request', config('queue.default') !== 'sync', 'QUEUE_CONNECTION='.config('queue.default')],
                ['Server errors emailed', filled(config('app.alert_email')), filled(config('app.alert_email')) ? 'ALERT_EMAIL set' : 'set ALERT_EMAIL'],
            ],
            'Business' => [
                ['Legal name', config('app.legal_name') !== 'InvoLeaf' && filled(config('app.legal_name')), 'LEGAL_NAME='.config('app.legal_name')],
                ['Contact address (an inbox someone reads)', (bool) filter_var(config('app.contact_email'), FILTER_VALIDATE_EMAIL), (string) config('app.contact_email')],
                ['Stripe live key', str_starts_with($secret, 'sk_live_') || str_starts_with($secret, 'rk_live_'), $secret === '' ? 'STRIPE_SECRET is empty' : (str_contains($secret, '_test_') ? 'a test key' : 'live')],
                ['Stripe webhook and prices', filled(config('services.stripe.webhook_secret')) && filled(config('services.stripe.prices.monthly')) && filled(config('services.stripe.prices.yearly')), 'run php artisan billing:setup with the live key'],
            ],
            'Running on its own' => [
                ...collect(BackgroundHealth::checks())->map(fn ($c, $name) => [ucfirst($name), $c['ok'], $c['detail']])->values()->all(),
                ['Nightly backup', $backup && $backup >= now()->subHours(26)->timestamp, $backup ? 'newest '.now()->diffForHumans(now()->setTimestamp($backup), ['syntax' => 1]).' ago in '.config('backup.path') : 'none yet in '.config('backup.path')],
                ['Weekly copy in Google Drive', (bool) $sent?->gt(now()->subDays(9)), $sent ? 'last sent '.$sent->diffForHumans() : 'set it up in Admin, Backups'],
            ],
        ];

        $failed = 0;
        foreach ($checks as $group => $rows) {
            $this->newLine();
            $this->line("<options=bold>{$group}</>");
            foreach ($rows as [$label, $ok, $detail]) {
                $failed += $ok ? 0 : 1;
                $this->line(($ok ? '  <fg=green>✓</>' : '  <fg=red>✗</>')." {$label}<fg=gray> · {$detail}</>");
            }
        }
        $this->newLine();
        $failed ? $this->error("{$failed} to do.") : $this->info('Ready.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
