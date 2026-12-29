<?php

namespace App\Http\Controllers;

use App\Enums\Feature;
use App\Http\Requests\InvoiceRequest;
use App\Models\Activity;
use App\Models\Invoice;
use App\Models\Team;
use App\Services\InvoiceWriter;
use App\Support\BusinessDay;
use App\Support\DocumentEmail;
use App\Support\Taxes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/** What the invoice and estimate controllers share: editor data, autosave, email defaults. */
trait EditsDocuments
{
    /**
     * Everything the editor needs besides the document itself. The free plan picks from its few saved clients
     * and products (Team::usableIds); a document keeps the client it already has.
     */
    private function editorProps(Request $request, ?Invoice $doc = null): array
    {
        $user = $request->user();
        $team = $user->currentTeam;
        $clientIds = $team->usableIds(Feature::Clients);
        $productIds = $team->usableIds(Feature::Products);

        return [
            'user' => $user->only('id', 'name', 'email'),
            // The document's own client stays, even from the trash
            'clients' => $user->clients()->withTrashed()
                ->where(fn ($q) => $q->whereKey($doc?->client_id ?? 0)
                    ->orWhere(fn ($q) => $q->whereNull('clients.deleted_at')
                        ->when($clientIds !== null, fn ($q) => $q->whereKey($clientIds))))
                ->orderBy('name')->get(),
            // Free plan, past its limit: shown locked, so looking for one doesn't come up empty
            'lockedClients' => $clientIds === null ? [] : $user->clients()->whereKeyNot(array_filter([...$clientIds, $doc?->client_id]))
                ->orderBy('name')->get(['clients.id', 'name', 'company_name', 'email']),
            'canAddClient' => $team->hasRoomFor(Feature::Clients),
            'products' => $team->products()->where('is_active', true)
                ->when($productIds !== null, fn ($q) => $q->whereKey($productIds))
                ->orderBy('name')->get(['id', 'name', 'description', 'unit_price', 'unit', 'tax_code']),
            'lockedProducts' => $productIds === null ? [] : $team->products()->where('is_active', true)
                ->whereKeyNot($productIds)->orderBy('name')->get(['id', 'name', 'description']),
            'taxCodes' => config('taxes.codes'),
            'taxByProvince' => config('taxes.by_province'),
            'provinces' => config('taxes.provinces'),
            'business' => $team->businessProfile(),
            'defaults' => [
                'from_name' => $team->name,
                'currency' => $team->default_currency ?: 'CAD',
                'terms_days' => $team->default_terms_days ?? 14,
                'tax_code' => $team->default_tax_code ?: Taxes::defaultFor($team->province, $team->country, 'none'),
                'tax_name' => $team->custom_tax_name,
                'tax_percent' => $team->custom_tax_rate,
                'notes' => $team->default_notes ?? 'Thank you for your business!',
                'terms' => $team->default_terms ?? '',
            ],
        ];
    }

    private function usedNumbers(Request $request, ?Invoice $except = null)
    {
        return Invoice::withoutGlobalScope('type')->withTrashed()
            ->where('team_id', $request->user()->current_team_id)
            ->when($except, fn ($q) => $q->whereKeyNot($except->id))
            ->pluck('invoice_number');
    }

    /**
     * On to the document's page. "Save & review email" opens the email there (composeInvoice or composeEstimate), which
     * already shows it was saved: a message would cover the Send button on a phone, so it only comes with a new number.
     */
    private function afterSave(InvoiceRequest $request, Invoice $doc, string $renumbered = '', bool $created = false): RedirectResponse
    {
        $compose = $doc->status === 'draft' && $request->boolean('compose_email');
        if ($compose) {
            Inertia::flash('compose'.ucfirst($doc::TYPE), $doc->id);
        }
        if (! $compose || $renumbered) {
            $this->toast("{$doc->invoice_number} saved".($created && $doc->status === 'sent' ? ' and marked sent.' : '.').$renumbered);
        }

        return redirect()->route($doc::TYPE.'s.show', $doc);
    }

    private function renumbered(InvoiceRequest $request, Invoice $doc): string
    {
        $asked = $request->validated('invoice_number');

        return $asked === $doc->invoice_number ? '' : " {$asked} was just used, so this one got the next number.";
    }

    private function autosaveDocument(InvoiceRequest $request, Invoice $doc)
    {
        abort_unless($doc->status === 'draft', 409, 'Only drafts are autosaved.');

        // Autosaves don't each make a history entry: one "edited the draft" per person per 15 minutes
        activity()->withoutLogs(fn () => app(InvoiceWriter::class)->update($doc, [...$request->validated(), 'status' => 'draft']));
        $recent = Activity::forSubject($doc)->causedBy($request->user())
            ->where('event', 'updated')->where('created_at', '>=', now()->subMinutes(15))->exists();
        if (! $recent) {
            activity($doc::TYPE)->performedOn($doc)->causedBy($request->user())->event('updated')->log('edited the draft');
        }

        return response()->json([
            'saved_at' => now()->toIso8601String(),
            'items' => $doc->items()->get(['id', 'description', 'quantity', 'rate', 'amount', 'tax_code']),
            'totals' => $doc->only('subtotal', 'tax_total', 'tax_breakdown', 'total'),
        ]);
    }

    /** A new draft with the same client and lines, dated today, with the next number. */
    private function duplicateDocument(Request $request, Invoice $doc): RedirectResponse
    {
        Gate::authorize('view', $doc);
        Gate::authorize('create', $doc::class);

        $team = $request->user()->currentTeam;
        $isEstimate = $doc::TYPE === 'estimate';
        $end = $isEstimate ? $doc->valid_until : $doc->due_date;
        $days = $doc->date && $end ? (int) $doc->date->diffInDays($end) : ($isEstimate ? 30 : (int) ($team->default_terms_days ?? 14));

        $copy = app(InvoiceWriter::class)->create($doc::class, $request->user(), [
            ...$doc->only('client_id', 'to_name', 'to_email', 'to_address', 'from_name', 'payment_terms', 'po_number', 'ship_to', 'discount', 'discount_type', 'shipping', 'currency', 'tax_percent', 'tax_name', 'quantity_label', 'notes', 'terms'),
            'invoice_number' => $doc::nextNumberFor($team->id),
            'auto_number' => true,
            'date' => BusinessDay::today()->toDateString(),
            'due_date' => $isEstimate ? null : BusinessDay::today()->addDays($days)->toDateString(),
            'valid_until' => $isEstimate ? BusinessDay::today()->addDays($days)->toDateString() : null,
            'status' => 'draft',
            ...($team->canUse(Feature::Deposits) ? $doc->only('deposit', 'deposit_type') : []),
            'items' => $doc->items->map(fn ($i) => $i->only('description', 'quantity', 'rate', 'tax_code', 'product_id'))->all(),
        ]);
        activity($doc::TYPE)->performedOn($copy)->causedBy($request->user())->event('created')
            ->log("duplicated {$doc->invoice_number} as {$copy->invoice_number}");

        $this->toast("{$copy->invoice_number} is a copy of {$doc->invoice_number}. Check it over, then send it.");

        return redirect()->route($isEstimate ? 'estimates.edit' : 'invoices.edit', $copy);
    }

    private function emailDefaults(Invoice $doc, Team $team): array
    {
        return DocumentEmail::defaults($doc->setRelation('team', $team));
    }
}
