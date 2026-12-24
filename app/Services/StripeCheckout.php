<?php

namespace App\Services;

use App\Mail\InvoicePaymentMail;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Team;
use App\Support\BusinessDay;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/**
 * "Pay now" with Stripe Checkout, using each business's own Stripe keys (Settings › Business).
 * Talks to Stripe's REST API directly; the webhook records the payment.
 */
class StripeCheckout
{
    private const API = 'https://api.stripe.com/v1';

    /**
     * A Checkout page for what's due now (the deposit first, then the balance); returns its URL. The invoice's open session is reused while
     * the amount is the same. One for an old amount is expired first, so two sessions can't both be paid. Returns
     * null when the previous session has just been paid and the webhook hasn't recorded it yet.
     */
    public function createSession(Invoice $invoice): ?string
    {
        $team = $invoice->team;
        $cents = (int) round($invoice->amountDueNow() * 100);
        $name = ($invoice->deposit_due > 0 ? 'Deposit for ' : '')."{$invoice->label()} {$invoice->invoice_number}";
        $api = fn () => Http::withToken($team->stripe_secret)->asForm()->timeout(15);

        if ($invoice->checkout_session_id) {
            if ((int) $invoice->checkout_amount === $cents && $invoice->checkout_expires_at?->gt(now()->addMinutes(10))) {
                return $invoice->checkout_url;
            }

            // Expiring fails if it was already paid (or has expired by itself): check which
            $endpoint = self::API.'/checkout/sessions/'.$invoice->checkout_session_id;
            $expired = $api()->post($endpoint.'/expire');
            if (! $expired->successful() || $expired->json('status') !== 'expired') {
                $status = $api()->get($endpoint)->throw()->json('status');
                if ($status === 'complete') {
                    return null;
                }
                if ($status !== 'expired') {
                    throw new \RuntimeException('Could not confirm expiry of the previous Checkout session.');
                }
            }
        }

        // Stripe allows 30 minutes to 24 hours; a day covers a client who opens it and comes back later
        $expires = now()->addHours(23)->startOfMinute();
        $response = $api()
            ->post(self::API.'/checkout/sessions', [
                'mode' => 'payment',
                'expires_at' => $expires->timestamp,
                'success_url' => $invoice->publicUrl().'?paid=1',
                'cancel_url' => $invoice->publicUrl(),
                'customer_email' => $invoice->billToEmail(),
                'client_reference_id' => (string) $invoice->id,
                'metadata' => ['invoice_id' => $invoice->id, 'team_id' => $team->id],
                'payment_intent_data' => [
                    'description' => "{$name} · {$team->name}",
                    'metadata' => ['invoice_id' => $invoice->id, 'team_id' => $team->id],
                ],
                'line_items' => [[
                    'quantity' => 1,
                    'price_data' => [
                        'currency' => strtolower($invoice->currency ?: 'CAD'),
                        'unit_amount' => $cents,
                        'product_data' => ['name' => $name, 'description' => $team->name],
                    ],
                ]],
            ]);

        $response->throw();

        $invoice->forceFill([
            'checkout_session_id' => $response->json('id'),
            'checkout_url' => $response->json('url'),
            'checkout_amount' => $cents,
            'checkout_expires_at' => $expires,
        ])->saveQuietly();

        return (string) $response->json('url');
    }

    /** checkout.session.expired: forget the session if it's still the invoice's open one. */
    public function forgetSession(Team $team, array $session): void
    {
        Invoice::withTrashed()->where('team_id', $team->id)->where('checkout_session_id', $session['id'] ?? '')
            ->update(['checkout_session_id' => null, 'checkout_url' => null, 'checkout_amount' => null, 'checkout_expires_at' => null]);
    }

    /** Is this webhook really from Stripe, for this team? (Stripe-Signature: t=…,v1=…) */
    public static function verify(string $payload, ?string $header, ?string $secret, int $tolerance = 300): bool
    {
        if (! $header || ! $secret) {
            return false;
        }

        $parts = collect(explode(',', $header))->mapToGroups(function ($part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');

            return [$k => $v];
        });
        $timestamp = (int) ($parts['t'][0] ?? 0);
        if (! $timestamp || abs(time() - $timestamp) > $tolerance) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

        return collect($parts['v1'] ?? [])->contains(fn ($sig) => hash_equals($expected, $sig));
    }

    /**
     * checkout.session.completed → a payment on the invoice (once, however often Stripe retries). Money that
     * arrived is always recorded: on an invoice moved to the trash meanwhile too, and above the balance if the
     * client paid twice.
     */
    public function recordPayment(Team $team, array $session): ?Payment
    {
        if (($session['payment_status'] ?? null) !== 'paid') {
            return null;
        }

        if (blank($session['id'] ?? null) || ($session['amount_total'] ?? 0) <= 0) {
            return null;
        }

        return DB::transaction(fn () => $this->savePayment($team, $session), 3);
    }

    private function savePayment(Team $team, array $session): ?Payment
    {
        $invoice = Invoice::withTrashed()->where('team_id', $team->id)->lockForUpdate()->find((int) ($session['metadata']['invoice_id'] ?? 0));
        if (! $invoice || (isset($session['currency']) && strtoupper($session['currency']) !== strtoupper($invoice->currency ?: 'CAD'))) {
            return null;
        }

        BusinessDay::use($team);
        $payment = Payment::firstOrCreate(['stripe_session_id' => $session['id']], [
            'team_id' => $team->id,
            'invoice_id' => $invoice->id,
            'amount' => round(((int) ($session['amount_total'] ?? 0)) / 100, 2),
            'paid_at' => BusinessDay::today(),
            'method' => 'stripe',
            'reference' => $session['payment_intent'] ?? null,
            'notes' => 'Paid online with Stripe',
        ]);

        if ($invoice->checkout_session_id === $session['id']) {
            $invoice->forceFill(['checkout_session_id' => null, 'checkout_url' => null, 'checkout_amount' => null, 'checkout_expires_at' => null])->saveQuietly();
        }

        if ($payment->wasRecentlyCreated) {
            $invoice->refresh();
            $receipt = InvoicePaymentMail::snapshot($invoice, $payment);
            if ($team->owner?->email) {
                Mail::to($team->owner->email)->queue(new InvoicePaymentMail($receipt, true));
            }
            $email = $invoice->billToEmail();
            if ($email && filter_var($email, FILTER_VALIDATE_EMAIL) && $invoice->client?->receive_email !== false) {
                Mail::to($email)->queue(new InvoicePaymentMail($receipt, false));
            }

            activity('invoice')->performedOn($invoice)->event('payment')->withProperties(['actor' => $invoice->billToName() ?: 'The client'])
                ->log('paid '.Money::format($payment->amount, $invoice->currency).' online for '.$invoice->invoice_number);
        }

        return $payment;
    }
}
