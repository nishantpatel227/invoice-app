<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Services\StripeCheckout;
use Illuminate\Http\Request;

/** Stripe tells us a Checkout payment went through. One endpoint per business, checked with its signing secret. */
class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, Team $team, StripeCheckout $stripe)
    {
        $payload = $request->getContent();

        if (! StripeCheckout::verify($payload, $request->header('Stripe-Signature'), $team->stripe_webhook_secret)) {
            return response()->json(['error' => 'Invalid signature'], 400);
        }

        $event = json_decode($payload, true);
        if (in_array($event['type'] ?? null, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)) {
            $stripe->recordPayment($team, $event['data']['object'] ?? []);
        } elseif (($event['type'] ?? null) === 'checkout.session.expired') {
            $stripe->forgetSession($team, $event['data']['object'] ?? []);
        }

        return response()->json(['received' => true]);
    }
}
