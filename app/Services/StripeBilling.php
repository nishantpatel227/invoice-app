<?php

namespace App\Services;

use App\Models\Team;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Pro subscription, on InvoLeaf's own Stripe account (config/services.php `stripe`).
 * Talks to Stripe's REST API directly, like StripeCheckout does for clients' Pay now links.
 * Stripe Checkout takes the first payment; the billing portal updates the card; the webhook
 * (BillingWebhookController) keeps the team in step through sync().
 */
class StripeBilling
{
    private const API = 'https://api.stripe.com/v1';

    /** Statuses that keep Pro. past_due is the grace period while Stripe retries a failed payment. */
    public const PAID_STATUSES = ['trialing', 'active', 'past_due'];

    /** Keys and both prices are set, so Pro can be bought. */
    public static function enabled(): bool
    {
        return filled(config('services.stripe.secret'))
            && filled(config('services.stripe.prices.monthly'))
            && filled(config('services.stripe.prices.yearly'));
    }

    /** The Stripe customer for the team, made the first time it's needed. */
    public function customerFor(Team $team): string
    {
        if ($team->stripe_customer_id) {
            return $team->stripe_customer_id;
        }

        $customer = $this->api()->post(self::API.'/customers', [
            'name' => $team->name,
            'email' => $team->business_email ?: $team->owner->email,
            'metadata' => ['team_id' => $team->id],
        ])->throw()->json();

        $team->forceFill(['stripe_customer_id' => $customer['id']])->save();

        return $customer['id'];
    }

    /** A Checkout page for Pro; returns its URL. On a trial, the first charge waits until the trial ends. */
    public function checkoutUrl(Team $team, string $interval): string
    {
        $params = [
            'mode' => 'subscription',
            'customer' => $this->customerFor($team),
            'client_reference_id' => (string) $team->id,
            'line_items' => [['price' => config("services.stripe.prices.{$interval}"), 'quantity' => 1]],
            'allow_promotion_codes' => 'true',
            'metadata' => ['team_id' => $team->id],
            'subscription_data' => ['metadata' => ['team_id' => $team->id]],
            'success_url' => route('billing.show', ['checkout' => 'done']),
            'cancel_url' => route('billing.show'),
            // The Stripe account belongs to the company behind the app, so checkout would show its name
            'branding_settings' => [
                'display_name' => config('app.name'),
                'icon' => ['type' => 'url', 'url' => asset('apple-touch-icon.png')],
                'button_color' => '#2B59C3',
            ],
        ];

        // No charge before the trial ends. Stripe needs that at least 48 hours away, so in the last two days the first
        // payment waits a little longer (the extra hour covers the time spent at checkout)
        if ($team->onTrial()) {
            $params['subscription_data']['trial_end'] = max($team->trial_ends_at->timestamp, now()->addHours(49)->timestamp);
        } elseif ($team->canStartTrial()) {
            // Buying without having tried it: the trial starts when checkout is finished (sync() records it), not before
            $params['subscription_data']['trial_period_days'] = (int) config('plans.trial_days');
        }

        return (string) $this->api()->post(self::API.'/checkout/sessions', $params)->throw()->json('url');
    }

    /** Stripe's billing portal: the card and billing details. Returns its URL. */
    public function portalUrl(Team $team): string
    {
        return (string) $this->api()->post(self::API.'/billing_portal/sessions', [
            'customer' => $this->customerFor($team),
            'return_url' => route('billing.show'),
        ])->throw()->json('url');
    }

    /** @return array<string, mixed> */
    public function subscription(string $id): array
    {
        return $this->api()->get(self::API.'/subscriptions/'.$id)->throw()->json();
    }

    /** Monthly ↔ yearly: Stripe bills the difference (or credits it) at once, not at the next renewal. */
    public function swap(Team $team, string $interval): void
    {
        $subscription = $this->subscription($team->stripe_subscription_id);

        $updated = $this->api()->post(self::API.'/subscriptions/'.$subscription['id'], [
            'items' => [['id' => $subscription['items']['data'][0]['id'], 'price' => config("services.stripe.prices.{$interval}")]],
            'proration_behavior' => 'always_invoice',
        ])->throw()->json();

        $this->sync($team, $updated);
    }

    /** Cancel at the end of the period already paid for (or take that back). */
    public function cancelAtPeriodEnd(Team $team, bool $cancel): void
    {
        $updated = $this->api()->post(self::API.'/subscriptions/'.$team->stripe_subscription_id, [
            'cancel_at_period_end' => $cancel ? 'true' : 'false',
        ])->throw()->json();

        $this->sync($team, $updated);
    }

    /** Has a subscription that keeps Pro on. */
    public function isActive(Team $team): bool
    {
        return $team->stripe_subscription_id && in_array($team->subscription_status, self::PAID_STATUSES, true);
    }

    /** Stop straight away, e.g. when the team is deleted. */
    public function cancelNow(Team $team): void
    {
        $this->api()->delete(self::API.'/subscriptions/'.$team->stripe_subscription_id)->throw();
    }

    /**
     * The latest plan receipts, newest first. These are InvoLeaf's own charges to the team, never the team's client invoices.
     *
     * @return list<array<string, mixed>>
     */
    public function receipts(Team $team): array
    {
        if (! $team->stripe_customer_id) {
            return [];
        }

        $invoices = $this->api()->get(self::API.'/invoices', ['customer' => $team->stripe_customer_id, 'limit' => 12, 'expand' => ['data.payments']])->throw()->json('data', []);
        $refunds = array_filter(array_map(self::paymentIntent(...), $invoices)) ? $this->refunds(['customer' => $team->stripe_customer_id]) : [];

        return array_values(array_map(
            fn ($i) => self::toReceipt($i, $refunds[self::paymentIntent($i) ?? ''] ?? 0),
            array_filter($invoices, fn ($i) => ($i['status'] ?? null) !== 'draft'),
        ));
    }

    /** One plan receipt with the card it was paid by, or null when it isn't this team's (the ID comes from the URL). */
    public function receipt(Team $team, string $id): ?array
    {
        if (! $team->stripe_customer_id || ! preg_match('/^in_[A-Za-z0-9]+$/', $id)) {
            return null;
        }

        $response = $this->api()->get(self::API.'/invoices/'.$id, ['expand' => ['payments.data.payment.payment_intent']]);
        if ($response->notFound()) {
            return null;
        }
        $invoice = $response->throw()->json();
        if (($invoice['customer'] ?? null) !== $team->stripe_customer_id || ($invoice['status'] ?? null) === 'draft') {
            return null;
        }

        $intent = self::paymentIntent($invoice);
        $refunded = $intent ? ($this->refunds(['payment_intent' => $intent])[$intent] ?? 0) : 0;

        return [...self::toReceipt($invoice, $refunded), 'card' => $this->cardFor($invoice)];
    }

    /** The payment that paid a Stripe invoice: an ID, or an object when expanded. */
    private static function paymentIntent(array $invoice): ?string
    {
        $intent = collect($invoice['payments']['data'] ?? [])->firstWhere('status', 'paid')['payment']['payment_intent'] ?? null;

        return is_array($intent) ? ($intent['id'] ?? null) : $intent;
    }

    /**
     * Cents refunded, by payment. Stripe keeps a refunded invoice as "paid"; only the charge knows.
     * shortcut: the latest 100 charges, page through them if the list ever shows more than 12 receipts.
     *
     * @return array<string, int>
     */
    private function refunds(array $filter): array
    {
        $charges = $this->api()->get(self::API.'/charges', [...$filter, 'limit' => 100])->throw()->json('data', []);

        return collect($charges)->where('amount_refunded', '>', 0)->pluck('amount_refunded', 'payment_intent')->all();
    }

    /** @return array{brand: string, last4: string}|null */
    private function cardFor(array $invoice): ?array
    {
        $payment = collect($invoice['payments']['data'] ?? [])->firstWhere('status', 'paid');
        $method = $payment['payment']['payment_intent']['payment_method'] ?? null;
        if (! is_string($method)) {
            return null;
        }

        try {
            $card = $this->api()->get(self::API.'/payment_methods/'.$method)->throw()->json('card');
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        return $card ? ['brand' => ucfirst((string) $card['brand']), 'last4' => (string) $card['last4']] : null;
    }

    /**
     * A Stripe invoice (list, single or webhook payload) as an InvoLeaf plan receipt. Amounts in dollars.
     * status: paid, refunded, part_refunded, credit (a paid invoice below zero, e.g. yearly → monthly), open (due), failed (open after a declined
     * attempt), uncollectible or void. $refunded is in cents.
     *
     * @return array<string, mixed>
     */
    public static function toReceipt(array $i, int $refunded = 0): array
    {
        $lines = $i['lines']['data'] ?? [];
        // The plan line, not a proration credit; a switch has only prorations, so take the new plan's charge (the first above zero)
        $main = collect($lines)->first(fn ($l) => ! ($l['parent']['subscription_item_details']['proration'] ?? false))
            ?? collect($lines)->first(fn ($l) => ($l['amount'] ?? 0) > 0)
            ?? ($lines[0] ?? []);
        $start = $main['period']['start'] ?? null;
        $end = $main['period']['end'] ?? null;
        $price = $main['pricing']['price_details']['price'] ?? $main['price']['id'] ?? null;
        $interval = match ($price) {
            config('services.stripe.prices.yearly') => 'year',
            config('services.stripe.prices.monthly') => 'month',
            default => $main['price']['recurring']['interval'] ?? ($start && $end && $end - $start > 40 * 86400 ? 'year' : 'month'),
        };
        $status = (string) ($i['status'] ?? '');
        $paidAt = $i['status_transitions']['paid_at'] ?? null;
        $date = fn ($t) => $t ? Carbon::createFromTimestamp($t, config('app.timezone'))->toDateString() : null;

        return [
            'id' => $i['id'],
            'number' => $i['number'] ?? null,
            'date' => $date($i['created'] ?? null),
            'paidAt' => $status === 'paid' ? $date($paidAt) : null,
            'periodStart' => $date($start),
            'periodEnd' => $date($end),
            'interval' => $interval,
            'total' => round(((int) ($i['total'] ?? 0)) / 100, 2),
            'amountPaid' => round(((int) ($i['amount_paid'] ?? 0)) / 100, 2),
            'refunded' => round($refunded / 100, 2),
            'currency' => strtoupper((string) ($i['currency'] ?? 'cad')),
            'status' => match (true) {
                $status === 'paid' && ($i['total'] ?? 0) < 0 => 'credit',
                $status === 'paid' && $refunded > 0 => $refunded >= ($i['amount_paid'] ?? 0) ? 'refunded' : 'part_refunded',
                $status === 'open' && ($i['attempt_count'] ?? 0) > 0 => 'failed',
                default => $status,
            },
            'lines' => array_map(fn ($l) => ['description' => (string) ($l['description'] ?? ''), 'amount' => round(((int) ($l['amount'] ?? 0)) / 100, 2)], $lines),
        ];
    }

    /** Copy a Stripe subscription onto the team and set its plan. Ignores an old, ended subscription when a newer one exists. */
    public function sync(Team $team, array $subscription): void
    {
        $status = (string) ($subscription['status'] ?? '');
        $paid = in_array($status, self::PAID_STATUSES, true);

        if ($team->stripe_subscription_id && $team->stripe_subscription_id !== $subscription['id'] && ! $paid) {
            return;
        }

        $item = $subscription['items']['data'][0] ?? [];
        // Newer API versions keep the period on the item; older ones on the subscription
        $periodEnd = $item['current_period_end'] ?? $subscription['current_period_end'] ?? null;

        $team->forceFill([
            'stripe_customer_id' => $team->stripe_customer_id ?: ($subscription['customer'] ?? null),
            'stripe_subscription_id' => $subscription['id'],
            'subscription_status' => $status,
            'subscription_interval' => $item['price']['recurring']['interval'] ?? null,
            'subscription_renews_at' => $periodEnd ? Carbon::createFromTimestamp($periodEnd) : null,
            'subscription_cancels' => (bool) ($subscription['cancel_at_period_end'] ?? false) || filled($subscription['cancel_at'] ?? null),
            'payment_failed_at' => $status === 'past_due' ? ($team->payment_failed_at ?? now()) : null,
            // Late news about an old subscription doesn't take away Pro given for free
            'plan' => $paid || $team->hasFreePro() ? 'paid' : 'free',
            'free_pro_until' => $paid ? null : $team->free_pro_until,
            // A trial that started at checkout: once per account, like one started in the app
            'trial_ends_at' => $team->trial_ends_at ?? (filled($subscription['trial_end'] ?? null) ? Carbon::createFromTimestamp($subscription['trial_end']) : null),
        ])->save();
    }

    private function api(): PendingRequest
    {
        return Http::withToken((string) config('services.stripe.secret'))->asForm()->acceptJson()->timeout(15);
    }
}
