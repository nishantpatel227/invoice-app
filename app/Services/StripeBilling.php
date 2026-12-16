<?php

namespace App\Services;

use App\Models\Team;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * The paid plan subscription, on InvoFlow's own Stripe account (config/services.php `stripe`).
 * Talks to Stripe's REST API directly, like StripeCheckout does for clients' Pay now links.
 * Stripe Checkout takes the first payment; the billing portal updates the card; the webhook
 * (BillingWebhookController) keeps the team in step through sync().
 */
class StripeBilling
{
    private const API = 'https://api.stripe.com/v1';

    /** Statuses that keep the paid plan. past_due is the grace period while Stripe retries a failed payment. */
    public const PAID_STATUSES = ['trialing', 'active', 'past_due'];

    /** Keys and both prices are set, so the paid plan can be bought. */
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

    /** A Checkout page for the paid plan; returns its URL. On a trial, the first charge waits until the trial ends. */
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
        ];

        // Stripe needs a trial end at least 48 hours away
        if ($team->onTrial() && $team->trial_ends_at->gt(now()->addDays(2))) {
            $params['subscription_data']['trial_end'] = $team->trial_ends_at->timestamp;
        }

        return (string) $this->api()->post(self::API.'/checkout/sessions', $params)->throw()->json('url');
    }

    /** Stripe's billing portal: card, receipts and billing details. Returns its URL. */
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

    /** Stop straight away, e.g. when the team is deleted. */
    public function cancelNow(Team $team): void
    {
        $this->api()->delete(self::API.'/subscriptions/'.$team->stripe_subscription_id)->throw();
    }

    /**
     * The latest receipts, newest first.
     *
     * @return list<array{number: ?string, date: string, total: float, currency: string, status: string, url: ?string, pdf: ?string}>
     */
    public function receipts(Team $team): array
    {
        if (! $team->stripe_customer_id) {
            return [];
        }

        $invoices = $this->api()->get(self::API.'/invoices', ['customer' => $team->stripe_customer_id, 'limit' => 12])->throw()->json('data', []);

        return array_values(array_map(fn (array $i) => [
            'number' => $i['number'] ?? null,
            'date' => Carbon::createFromTimestamp($i['created'])->toDateString(),
            'total' => round(((int) $i['total']) / 100, 2),
            'currency' => strtoupper($i['currency']),
            'status' => $i['status'],
            'url' => $i['hosted_invoice_url'] ?? null,
            'pdf' => $i['invoice_pdf'] ?? null,
        ], array_filter($invoices, fn ($i) => ($i['status'] ?? null) !== 'draft')));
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
            'plan' => $paid ? 'paid' : 'free',
        ])->save();
    }

    private function api(): PendingRequest
    {
        return Http::withToken((string) config('services.stripe.secret'))->asForm()->acceptJson()->timeout(15);
    }
}
