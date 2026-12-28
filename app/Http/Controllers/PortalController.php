<?php

namespace App\Http\Controllers;

use App\Enums\Feature;
use App\Models\Client;
use App\Models\Estimate;
use App\Models\Invoice;
use App\Models\Team;
use App\Notifications\EstimateAnswered;
use App\Services\StripeCheckout;
use App\Support\BusinessDay;
use App\Support\ClientStatement;
use App\Support\InvoicePdf;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * What clients see, without an account: an invoice or estimate by its private link,
 * and their own page listing everything sent to them. Links are long random tokens.
 */
class PortalController extends Controller
{
    public function client(Request $request, string $token)
    {
        $client = Client::where('portal_token', $token)->firstOrFail();
        $team = $client->team;
        BusinessDay::use($team);
        // The client's own page is a paid feature; links to single invoices keep working
        abort_unless($team?->canUse(Feature::Portal), 404);

        $invoices = Invoice::where('client_id', $client->id)->where('status', '!=', 'draft')->latest('date')->latest('id')->get();
        $estimates = Estimate::where('client_id', $client->id)->where('status', '!=', 'draft')->latest('date')->latest('id')->get();
        $row = fn (Invoice $d) => [
            'number' => $d->invoice_number, 'date' => $d->date?->toDateString(), 'due_date' => $d->due_date?->toDateString(),
            'valid_until' => $d->valid_until?->toDateString(), 'total' => $d->total, 'balance' => $d->balance,
            'currency' => $d->currency, 'status' => $d->display_status, 'url' => $d->publicUrl(),
        ];

        return Inertia::render('Portal/Client', [
            'business' => $this->business($team),
            'client' => ['name' => $client->name],
            'invoices' => $invoices->map($row),
            'estimates' => $estimates->map($row),
            'statementUrl' => $team->canUse(Feature::Statements) ? route('portal.statement', $token) : null,
            'outstanding' => $invoices->where('status', 'sent')->groupBy('currency')->map(fn ($g) => round($g->sum('balance'), 2)),
        ]);
    }

    /** Everything the client owes, as a PDF. */
    public function statement(string $token)
    {
        $client = Client::where('portal_token', $token)->firstOrFail();
        abort_unless($client->team?->canUse(Feature::Portal) && $client->team->canUse(Feature::Statements), 404);
        BusinessDay::use($client->team);

        return ClientStatement::pdf($client)->stream(ClientStatement::filename($client));
    }

    public function document(Request $request, string $token)
    {
        $doc = $this->find($token);
        $this->trackView($request, $doc);
        $team = $doc->team;
        $isEstimate = $doc instanceof Estimate;

        return Inertia::render('Portal/Document', [
            'business' => $this->business($team),
            'type' => $doc::TYPE,
            'document' => [
                ...$doc->only(['invoice_number', 'from_name', 'to_name', 'to_address', 'po_number', 'payment_terms', 'notes', 'terms', 'subtotal', 'discount', 'discount_type', 'discount_amount', 'shipping', 'tax_total', 'tax_breakdown', 'total', 'balance', 'amount_paid', 'deposit_due', 'late_fee', 'currency', 'quantity_label', 'display_status', 'status']),
                'date' => $doc->date?->toDateString(),
                'due_date' => $doc->due_date?->toDateString(),
                'valid_until' => $doc->valid_until?->toDateString(),
                'items' => $doc->items->map->only('description', 'quantity', 'rate', 'amount', 'tax_code'),
            ],
            'client' => $doc->client?->only('name', 'company_name', 'email', 'billing_address_line1', 'billing_address_line2', 'billing_city', 'billing_state', 'billing_postal_code', 'billing_country'),
            'payments' => $isEstimate ? [] : $doc->payments->map(fn ($p) => ['amount' => $p->amount, 'paid_at' => $p->paid_at->toDateString(), 'method' => $p->method]),
            'attachments' => $isEstimate ? [] : $doc->attachments->map(fn ($a) => ['name' => $a->name, 'size' => $a->size, 'url' => route('portal.attachment', [$token, $a->id])]),
            'canPay' => $doc->canBePaidOnline(),
            'canRespond' => $isEstimate && $team->canUse(Feature::Estimates) && $doc->status === 'sent' && ! $doc->converted_invoice_id && ! ($doc->valid_until?->lt(BusinessDay::today())),
            'justPaid' => $request->boolean('paid'),
            'portalUrl' => $team->canUse(Feature::Portal) ? $doc->client?->portalUrl() : null,
            'taxCodes' => config('taxes.codes'),
            'urls' => [
                'pdf' => route('portal.pdf', $token),
                'pay' => route('portal.pay', $token),
                'respond' => route('portal.respond', $token),
            ],
        ]);
    }

    public function pdf(string $token)
    {
        return InvoicePdf::stream($this->find($token));
    }

    public function attachment(string $token, int $attachment)
    {
        return $this->find($token)->attachments()->findOrFail($attachment)->download();
    }

    /** The Pay button on the invoice page. */
    public function pay(string $token, StripeCheckout $stripe)
    {
        $doc = $this->find($token);
        abort_unless($doc->canBePaidOnline(), 404);

        $url = $this->checkout($doc, $stripe);

        return $url ? Inertia::location($url) : back();
    }

    /**
     * The stable pay link printed on the PDF and in the email: straight to Stripe Checkout for what's owed now.
     * When it can't be paid online (paid already, Stripe disconnected, not on a plan with online payments),
     * the client lands on the invoice with a note instead. Drafts and deleted invoices aren't found.
     */
    public function payLink(string $token, StripeCheckout $stripe)
    {
        $doc = $this->find($token);
        abort_if($doc instanceof Estimate, 404);
        $page = redirect()->route('portal.document', $token);

        if ($doc->status === 'paid' || $doc->balance <= 0) {
            $this->toast('This invoice is already paid. Thank you!', 'info');

            return $page;
        }
        if (! $doc->canBePaidOnline()) {
            $this->toast('Online payment isn’t available for this invoice. Contact '.$doc->team->name.' to pay another way.', 'info');

            return $page;
        }

        $url = $this->checkout($doc, $stripe);

        return $url ? redirect()->away($url) : $page;
    }

    /** Stripe Checkout's URL, or null with a message for the next page. */
    private function checkout(Invoice $doc, StripeCheckout $stripe): ?string
    {
        try {
            $url = $stripe->createSession($doc);
            if (! $url) {
                $this->toast('Your payment is going through. This page updates once Stripe confirms it.', 'info');
            }

            return $url;
        } catch (\Throwable $e) {
            report($e);
            $this->toast('Online payment isn’t available right now. Please try again later or contact '.$doc->team->name.'.', 'error');

            return null;
        }
    }

    public function respond(Request $request, string $token)
    {
        $doc = $this->find($token);
        abort_unless($doc instanceof Estimate && $doc->team->canUse(Feature::Estimates) && $doc->status === 'sent' && ! $doc->converted_invoice_id, 404);
        $data = $request->validate(['decision' => 'required|in:accepted,declined', 'comment' => 'nullable|string|max:1000']);

        if ($doc->valid_until?->lt(BusinessDay::today())) {
            $this->toast('This estimate has expired. Ask '.$doc->team->name.' for a new one.', 'error');

            return back();
        }

        $doc->update(['status' => $data['decision']]);
        activity('estimate')->performedOn($doc)->event($data['decision'])
            ->withProperties(array_filter(['actor' => $doc->billToName() ?: 'The client', 'comment' => $data['comment'] ?? null]))
            ->log($data['decision'].' '.$doc->invoice_number);
        $doc->team->owner?->notify(new EstimateAnswered($doc, $data['decision'], $data['comment'] ?? null));

        $this->toast($data['decision'] === 'accepted'
            ? 'Thank you! '.$doc->team->name.' has been told you accepted.'
            : 'Thanks for letting us know. '.$doc->team->name.' has been told.');

        return back();
    }

    /** Clients of a business on Pro see only that business; the free plan mentions InvoLeaf. */
    private function business(Team $team): array
    {
        return [...$team->businessProfile(), 'shows_involeaf' => $team->currentPlan() === 'free'];
    }

    /** By token, whichever type it is. Drafts and deleted documents aren't shown. */
    private function find(string $token): Invoice
    {
        $type = Invoice::withoutGlobalScope('type')->where('public_token', $token)->value('type');
        $class = $type === 'estimate' ? Estimate::class : Invoice::class;

        $doc = $class::with(['items', 'client', 'team', 'payments'])->where('public_token', $token)->where('status', '!=', 'draft')->first();
        abort_unless($doc !== null, 404);
        BusinessDay::use($doc->team);

        return $doc;
    }

    /** The first time the client opens it (not someone from the business), note it. */
    private function trackView(Request $request, Invoice $doc): void
    {
        if ($doc->viewed_at || ($request->user() && $request->user()->belongsToTeam($doc->team))) {
            return;
        }

        $doc->forceFill(['viewed_at' => now()])->saveQuietly();
        activity($doc::TYPE)->performedOn($doc)->event('viewed')->withProperties(['actor' => $doc->billToName() ?: 'The client'])
            ->log('viewed '.$doc->invoice_number);
    }
}
