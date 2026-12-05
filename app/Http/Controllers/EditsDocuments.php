<?php

namespace App\Http\Controllers;

use App\Http\Requests\InvoiceRequest;
use App\Models\Activity;
use App\Models\Invoice;
use App\Models\Team;
use App\Services\InvoiceWriter;
use App\Support\DocumentEmail;
use App\Support\Taxes;
use Illuminate\Http\Request;

/** What the invoice and estimate controllers share: editor data, autosave, email defaults. */
trait EditsDocuments
{
    /** Everything the editor needs besides the document itself. */
    private function editorProps(Request $request): array
    {
        $user = $request->user();
        $team = $user->currentTeam;

        return [
            'user' => $user->only('id', 'name', 'email'),
            'clients' => $user->clients()->orderBy('name')->get(),
            'products' => $team->products()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'description', 'unit_price', 'unit', 'tax_code']),
            'taxCodes' => config('taxes.codes'),
            'taxByProvince' => config('taxes.by_province'),
            'provinces' => config('taxes.provinces'),
            'business' => $team->businessProfile(),
            'defaults' => [
                'from_name' => $team->name,
                'currency' => $team->default_currency ?: 'CAD',
                'terms_days' => $team->default_terms_days ?? 14,
                'tax_code' => $team->default_tax_code ?: Taxes::defaultFor($team->province, $team->country, 'none'),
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

    private function emailDefaults(Invoice $doc, Team $team): array
    {
        return DocumentEmail::defaults($doc->setRelation('team', $team));
    }
}
