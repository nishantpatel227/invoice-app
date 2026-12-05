<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Team;
use App\Support\Money;
use Illuminate\Support\Facades\Http;

/**
 * "Pay now" with Stripe Checkout, using each business's own Stripe keys (Settings › Business).
 * Talks to Stripe's REST API directly; the webhook records the payment.
 */
class StripeCheckout
{
    private const API = 'https://api.stripe.com/v1';

    /** A Checkout page for what's left on the invoice; returns its URL. */
    public function createSession(Invoice $invoice): string
    {
        $team = $invoice->team;
        $cents = (int) round($invoice->balance * 100);

        $response = Http::withToken($team->stripe_secret)->asForm()->timeout(15)
            ->post(self::API.'/checkout/sessions', [
                'mode' => 'payment',
                'success_url' => $invoice->publicUrl().'?paid=1',
                'cancel_url' => $invoice->publicUrl(),
                'customer_email' => $invoice->client?->email ?: null,
                'client_reference_id' => (string) $invoice->id,
                'metadata' => ['invoice_id' => $invoice->id, 'team_id' => $team->id],
                'payment_intent_data' => [
                    'description' => "{$invoice->label()} {$invoice->invoice_number} · {$team->name}",
                    'metadata' => ['invoice_id' => $invoice->id, 'team_id' => $team->id],
                ],
                'line_items' => [[
                    'quantity' => 1,
                    'price_data' => [
                        'currency' => strtolower($invoice->currency ?: 'CAD'),
                        'unit_amount' => $cents,
                        'product_data' => ['name' => "{$invoice->label()} {$invoice->invoice_number}", 'description' => $team->name],
                    ],
                ]],
            ]);

        $response->throw();

        return (string) $response->json('url');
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

    /** checkout.session.completed → a payment on the invoice (once, however often Stripe retries). */
    public function recordPayment(Team $team, array $session): ?Payment
    {
        if (($session['payment_status'] ?? null) !== 'paid') {
            return null;
        }

        $invoice = Invoice::where('team_id', $team->id)->find((int) ($session['metadata']['invoice_id'] ?? 0));
        if (! $invoice) {
            return null;
        }

        $payment = Payment::firstOrCreate(['stripe_session_id' => $session['id']], [
            'team_id' => $team->id,
            'invoice_id' => $invoice->id,
            'amount' => round(((int) ($session['amount_total'] ?? 0)) / 100, 2),
            'paid_at' => today(),
            'method' => 'stripe',
            'reference' => $session['payment_intent'] ?? null,
            'notes' => 'Paid online with Stripe',
        ]);

        if ($payment->wasRecentlyCreated) {
            activity('invoice')->performedOn($invoice)->event('payment')->withProperties(['actor' => $invoice->client?->name ?? 'The client'])
                ->log('paid '.Money::format($payment->amount, $invoice->currency).' online for '.$invoice->invoice_number);
        }

        return $payment;
    }
}
