<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Notifications\PaymentFailed;
use App\Notifications\PaymentReceived;
use App\Services\StripeBilling;
use App\Services\StripeCheckout;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Stripe tells InvoLeaf about the paid plan subscription: started, renewed, payment failed, cancelled, ended.
 * Checked with STRIPE_WEBHOOK_SECRET. Subscriptions are read back from Stripe, so events that arrive late or
 * out of order still leave the team with the latest state. A failure answers 500 and Stripe sends it again.
 */
class BillingWebhookController extends Controller
{
    public function __invoke(Request $request, StripeBilling $billing)
    {
        $payload = $request->getContent();
        if (! StripeCheckout::verify($payload, $request->header('Stripe-Signature'), config('services.stripe.webhook_secret'))) {
            return response()->json(['error' => 'Invalid signature'], 400);
        }

        $event = json_decode($payload, true);
        $object = $event['data']['object'] ?? [];

        match ($event['type'] ?? null) {
            'checkout.session.completed' => $this->checkoutCompleted($billing, $object),
            'customer.subscription.created', 'customer.subscription.updated', 'customer.subscription.paused',
            'customer.subscription.resumed', 'customer.subscription.deleted' => $this->subscriptionChanged($billing, $object, $event['type']),
            'invoice.payment_failed' => $this->paymentFailed($event, $object),
            'invoice.paid' => $this->paid($object),
            default => null,
        };

        return response()->json(['received' => true]);
    }

    private function checkoutCompleted(StripeBilling $billing, array $session): void
    {
        if (($session['mode'] ?? null) !== 'subscription' || ! ($team = Team::find((int) ($session['client_reference_id'] ?? 0)))) {
            return;
        }

        if (! $team->stripe_customer_id && filled($session['customer'] ?? null)) {
            $team->forceFill(['stripe_customer_id' => $session['customer']])->save();
        }
        if (filled($session['subscription'] ?? null)) {
            $billing->sync($team, $billing->subscription($session['subscription']));
        }
    }

    private function subscriptionChanged(StripeBilling $billing, array $subscription, string $type): void
    {
        if (! ($team = $this->teamFor($subscription))) {
            return;
        }

        // A deleted subscription is final; anything else is read back for its latest state
        $billing->sync($team, $type === 'customer.subscription.deleted' ? $subscription : $billing->subscription($subscription['id']));
    }

    /** Email the owner once per failed attempt; the plan stays paid while Stripe retries (past_due). */
    private function paymentFailed(array $event, array $invoice): void
    {
        if (! ($team = $this->teamFor($invoice))) {
            return;
        }

        $team->forceFill(['payment_failed_at' => $team->payment_failed_at ?? now()])->save();

        if (Cache::add('billing-payment-failed:'.$invoice['id'].':'.($invoice['attempt_count'] ?? 0), true, now()->addDays(3))) {
            $retry = $invoice['next_payment_attempt'] ?? null;
            $team->owner?->notify(new PaymentFailed($team, route('billing.show'), $retry ? Carbon::createFromTimestamp($retry) : null));
        }
    }

    /** Clears a failed payment, and emails the owner once per Stripe invoice that took money ($0 trial invoices and credits don't). */
    private function paid(array $invoice): void
    {
        if (! ($team = $this->teamFor($invoice))) {
            return;
        }

        $team->forceFill(['payment_failed_at' => null])->save();

        if (($invoice['amount_paid'] ?? 0) > 0 && ($invoice['total'] ?? 0) > 0 && Cache::add('billing-payment-received:'.$invoice['id'], true, now()->addDays(30))) {
            $team->owner?->notify(new PaymentReceived($team, StripeBilling::toReceipt($invoice)));
        }
    }

    /** By the team_id we put in the metadata, otherwise by Stripe customer. */
    private function teamFor(array $object): ?Team
    {
        $id = (int) ($object['metadata']['team_id'] ?? 0);

        return ($id ? Team::find($id) : null)
            ?? (filled($object['customer'] ?? null) ? Team::where('stripe_customer_id', $object['customer'])->first() : null);
    }
}
