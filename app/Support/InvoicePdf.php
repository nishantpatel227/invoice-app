<?php

namespace App\Support;

use App\Enums\Feature;
use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

/** The PDF for an invoice or estimate: downloads, email attachments and the client portal. */
class InvoicePdf
{
    public static function make(Invoice $doc)
    {
        $doc->loadMissing(['items', 'client', 'team', 'payments']);
        $team = $doc->team;

        // The logo is embedded so DomPDF never fetches anything over the network
        $logo = null;
        if ($team?->logo_path && Storage::disk('public')->exists($team->logo_path)) {
            $mime = Storage::disk('public')->mimeType($team->logo_path) ?: 'image/png';
            $logo = 'data:'.$mime.';base64,'.base64_encode(Storage::disk('public')->get($team->logo_path));
        }

        return self::render(
            $doc,
            $team?->businessProfile() ?? ['name' => $doc->from_name, 'address' => []],
            $logo,
            // The "view and pay online" link is part of the client portal (paid plan)
            $doc::TYPE === 'invoice' && $doc->status !== 'draft' && $doc->balance > 0 && $team?->canUse(Feature::Portal) ? $doc->publicUrl() : null,
        );
    }

    public static function render(Invoice $doc, array $business, ?string $logo, ?string $payUrl = null, bool $guest = false)
    {
        return Pdf::loadView('invoices.print', [
            'invoice' => $doc,
            'business' => $business,
            'logo' => $logo,
            'taxLabels' => collect(config('taxes.codes'))->map(fn ($t) => $t['label']),
            'payUrl' => $payUrl,
            'guest' => $guest,
        ])->setPaper('letter');
    }

    public static function filename(Invoice $doc): string
    {
        return strtolower($doc->label()).'-'.preg_replace('/[^A-Za-z0-9_-]+/', '-', $doc->invoice_number).'.pdf';
    }

    public static function stream(Invoice $doc)
    {
        return static::make($doc)->stream(static::filename($doc));
    }

    public static function output(Invoice $doc): string
    {
        return static::make($doc)->output();
    }
}
