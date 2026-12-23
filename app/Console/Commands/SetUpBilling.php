<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/** Safe to run again: it reuses the product prices and webhook it made before. */
class SetUpBilling extends Command
{
    private const API = 'https://api.stripe.com/v1';

    /** What BillingWebhookController handles. */
    private const EVENTS = [
        'checkout.session.completed',
        'customer.subscription.created', 'customer.subscription.updated', 'customer.subscription.paused',
        'customer.subscription.resumed', 'customer.subscription.deleted',
        'invoice.paid', 'invoice.payment_failed',
    ];

    protected $signature = 'billing:setup';

    protected $description = 'Create the paid plan prices and webhook in Stripe and save the STRIPE_* settings in .env';

    public function handle(): int
    {
        $key = trim((string) $this->secret('Stripe secret key for '.config('app.url').' (hidden while you paste)'));
        if (! preg_match('/^(sk|rk)_(test|live)_\w+$/', $key, $match)) {
            $this->error('That is not a Stripe secret key. It starts with sk_test_ or sk_live_.');

            return self::FAILURE;
        }
        if ($match[2] === 'live' && ! $this->confirm('This is a LIVE key: real cards will be charged on '.config('app.url').'. Continue?')) {
            return self::FAILURE;
        }

        $stripe = Http::withToken($key)->asForm()->acceptJson()->timeout(20)->throw();
        $settings = [
            'STRIPE_SECRET' => $key,
            'STRIPE_PRICE_MONTHLY' => $monthly = $this->price($stripe, 'monthly'),
            'STRIPE_PRICE_YEARLY' => $this->price($stripe, 'yearly', $monthly),
        ];

        $url = route('billing.webhook');
        if (preg_match('/(\.test|\.localhost|^localhost|^127\.0\.0\.1)$/', (string) parse_url($url, PHP_URL_HOST))) {
            $this->line("Stripe can't reach this computer. Run: stripe listen --forward-to {$url}");
            $this->line('and put the whsec_ value it prints in STRIPE_WEBHOOK_SECRET.');
        } elseif (collect($stripe->get(self::API.'/webhook_endpoints', ['limit' => 100])->json('data'))->contains('url', $url)) {
            $this->warn('The webhook already exists, so STRIPE_WEBHOOK_SECRET was left as it is.');
        } else {
            $settings['STRIPE_WEBHOOK_SECRET'] = $stripe->post(self::API.'/webhook_endpoints', [
                'url' => $url,
                'enabled_events' => self::EVENTS,
            ])->json('secret');
        }

        $this->save($settings);
        if ($this->laravel->configurationIsCached()) {
            $this->call('config:cache');
        }
        $this->info('Done. Saved in .env: '.implode(', ', array_keys($settings)));

        return self::SUCCESS;
    }

    /** The price for config/plans.php, made if this Stripe account doesn't have it. Yearly joins the monthly price's product. */
    private function price(PendingRequest $stripe, string $interval, ?string $sibling = null): string
    {
        $lookup = "involeaf_{$interval}";
        $amount = (int) round(config("plans.prices.{$interval}") * 100);
        $found = $stripe->get(self::API.'/prices', ['lookup_keys' => [$lookup], 'active' => 'true'])->json('data.0');
        if ($found && $found['unit_amount'] === $amount) {
            return $found['id'];
        }

        $product = $found['product'] ?? ($sibling ? $stripe->get(self::API.'/prices/'.$sibling)->json('product') : null);

        return $stripe->post(self::API.'/prices', [
            'currency' => strtolower(config('plans.currency')),
            'unit_amount' => $amount,
            'recurring' => ['interval' => $interval === 'monthly' ? 'month' : 'year'],
            'lookup_key' => $lookup,
            'transfer_lookup_key' => 'true',
            ...($product ? ['product' => $product] : ['product_data' => ['name' => config('app.name').' paid plan']]),
        ])->json('id');
    }

    /** @param array<string, string> $settings */
    private function save(array $settings): void
    {
        $file = $this->laravel->environmentFilePath();
        $env = (string) file_get_contents($file);
        foreach ($settings as $name => $value) {
            $env = preg_replace("/^{$name}=.*$/m", "{$name}={$value}", $env, -1, $count);
            if (! $count) {
                $env = rtrim($env)."\n{$name}={$value}\n";
            }
        }
        file_put_contents($file, $env, LOCK_EX);
    }
}
