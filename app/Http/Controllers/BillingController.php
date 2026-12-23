<?php

namespace App\Http\Controllers;

use App\Services\StripeBilling;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Settings › Billing: the team's plan, subscribing, switching monthly/yearly, cancelling and receipts. Owners only. */
class BillingController extends Controller
{
    public function __construct(private StripeBilling $billing) {}

    public function show(Request $request)
    {
        $team = $request->user()->currentTeam;
        Gate::authorize('manage', $team);

        return Inertia::render('Settings/Billing', [
            'subscription' => $team->stripe_subscription_id ? [
                'status' => $team->subscription_status,
                'interval' => $team->subscription_interval,
                'renewsAt' => $team->subscription_renews_at?->toIso8601String(),
                'cancels' => $team->subscription_cancels,
                'paymentFailedAt' => $team->payment_failed_at?->toIso8601String(),
            ] : null,
            'prices' => config('plans.prices'),
            'currency' => config('plans.currency'),
            'enabled' => StripeBilling::enabled(),
            'hasCustomer' => filled($team->stripe_customer_id),
            'justSubscribed' => $request->query('checkout') === 'done',
            'receipts' => Inertia::defer(function () use ($team) {
                try {
                    return StripeBilling::enabled() ? $this->billing->receipts($team) : [];
                } catch (\Throwable $e) {
                    report($e);

                    return null;
                }
            }),
        ]);
    }

    public function checkout(Request $request)
    {
        $team = $request->user()->currentTeam;
        Gate::authorize('manage', $team);
        $interval = $request->validate(['interval' => ['required', Rule::in(['monthly', 'yearly'])]])['interval'];

        if (! StripeBilling::enabled()) {
            $this->toast('Upgrading isn’t open yet. Your plan hasn’t changed.', 'error');

            return back();
        }
        if ($this->subscribed($team)) {
            $this->toast('You’re already on the paid plan.', 'info');

            return redirect()->route('billing.show');
        }
        // Buying without having tried it: the trial starts now and the first charge waits until it ends
        if ($team->canStartTrial()) {
            $team->startTrial();
        }

        return $this->toStripe(fn () => $this->billing->checkoutUrl($team, $interval));
    }

    /** The 30-day trial of the paid plan, no card: once per account, started when the owner asks for it. */
    public function trial(Request $request)
    {
        $team = $request->user()->currentTeam;
        Gate::authorize('manage', $team);

        if (! $team->canStartTrial()) {
            $this->toast($team->onTrial() ? 'Your free trial is already on.' : 'This team has already had its free trial.', 'info');

            return back();
        }
        $team->startTrial();
        $this->toast('Your free trial has started. Every paid feature is on until '.$team->trial_ends_at->format('M j').'.');

        return back();
    }

    /** One plan receipt, in InvoLeaf. Only the owner, and only a Stripe invoice of this team's Stripe customer. */
    public function receipt(Request $request, string $receipt)
    {
        [$team, $data] = $this->findReceipt($request, $receipt);

        return Inertia::render('Settings/BillingReceipt', ['receipt' => $data, 'team' => $team->name]);
    }

    public function receiptPdf(Request $request, string $receipt)
    {
        [$team, $data] = $this->findReceipt($request, $receipt);

        return Pdf::loadView('billing.receipt', ['receipt' => $data, 'team' => $team, 'seller' => config('app.legal_name')])
            ->setPaper('letter')
            ->download('involeaf-'.($data['status'] === 'credit' ? 'credit-note' : 'receipt').'-'.preg_replace('/[^A-Za-z0-9_-]+/', '-', $data['number'] ?? $data['id']).'.pdf');
    }

    private function findReceipt(Request $request, string $id): array
    {
        $team = $request->user()->currentTeam;
        Gate::authorize('manage', $team);
        abort_unless(StripeBilling::enabled(), 404);

        try {
            $data = $this->billing->receipt($team, $id);
        } catch (RequestException|ConnectionException $e) {
            report($e);
            $this->toast('Stripe isn’t answering right now, so the receipt can’t be shown. Please try again in a minute.', 'error');

            throw new HttpResponseException(redirect()->route('billing.show'));
        }
        abort_if($data === null, 404);

        return [$team, $data];
    }

    /** Stripe's page for the card on file and billing details. */
    public function portal(Request $request)
    {
        $team = $request->user()->currentTeam;
        Gate::authorize('manage', $team);
        abort_unless(StripeBilling::enabled() && $team->stripe_customer_id, 404);

        return $this->toStripe(fn () => $this->billing->portalUrl($team));
    }

    public function interval(Request $request)
    {
        $team = $request->user()->currentTeam;
        Gate::authorize('manage', $team);
        $interval = $request->validate(['interval' => ['required', Rule::in(['monthly', 'yearly'])]])['interval'];
        abort_unless($this->subscribed($team), 404);

        if ($team->subscription_interval === ($interval === 'monthly' ? 'month' : 'year')) {
            return back();
        }

        return $this->attempt(fn () => $this->billing->swap($team, $interval), $interval === 'yearly'
            ? 'Switched to yearly billing. Stripe credits what’s left of this month.'
            : 'Switched to monthly billing from your next renewal date.');
    }

    public function cancel(Request $request)
    {
        $team = $request->user()->currentTeam;
        Gate::authorize('manage', $team);
        abort_unless($this->subscribed($team), 404);

        return $this->attempt(fn () => $this->billing->cancelAtPeriodEnd($team, true),
            fn () => 'Cancelled. You keep the paid plan until '.$team->fresh()->subscription_renews_at?->format('F j, Y').', then move to the free plan.');
    }

    public function resume(Request $request)
    {
        $team = $request->user()->currentTeam;
        Gate::authorize('manage', $team);
        abort_unless($this->subscribed($team) && $team->subscription_cancels, 404);

        return $this->attempt(fn () => $this->billing->cancelAtPeriodEnd($team, false), 'Your paid plan will carry on renewing.');
    }

    private function subscribed($team): bool
    {
        return $team->stripe_subscription_id && in_array($team->subscription_status, StripeBilling::PAID_STATUSES, true);
    }

    private function toStripe(callable $url)
    {
        try {
            return Inertia::location($url());
        } catch (\Throwable $e) {
            report($e);
            $this->toast('Stripe isn’t answering right now. Please try again in a minute.', 'error');

            return back();
        }
    }

    private function attempt(callable $action, string|callable $message)
    {
        try {
            $action();
            $this->toast(is_callable($message) ? $message() : $message);
        } catch (\Throwable $e) {
            report($e);
            $this->toast('Stripe isn’t answering right now. Nothing changed; please try again in a minute.', 'error');
        }

        return back();
    }
}
