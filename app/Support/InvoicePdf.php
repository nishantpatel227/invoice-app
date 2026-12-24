<?php

namespace App\Support;

use App\Enums\Feature;
use App\Models\Invoice;
use App\Models\Team;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

/** The PDF for an invoice or estimate: downloads, email attachments and the client portal. */
class InvoicePdf
{
    public static function make(Invoice $doc)
    {
        $doc->loadMissing(['items', 'client', 'team', 'payments']);
        $team = $doc->team;

        return self::render(
            $doc,
            $team?->businessProfile() ?? ['name' => $doc->from_name, 'address' => []],
            self::logo($team),
            self::onlineLink($doc),
        );
    }

    /** Embedded, so DomPDF never fetches anything over the network. */
    public static function logo(?Team $team): ?string
    {
        if (! $team?->logo_path || ! Storage::disk('public')->exists($team->logo_path)) {
            return null;
        }
        $mime = Storage::disk('public')->mimeType($team->logo_path) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode(Storage::disk('public')->get($team->logo_path));
    }

    /**
     * The link at the foot of a sent invoice with something owed: the stable pay link when the business takes
     * card payments, otherwise the invoice's page (both need the paid plan's client portal). None on drafts,
     * paid invoices and estimates.
     *
     * @return array{url: string, pay: bool}|null
     */
    public static function onlineLink(Invoice $doc): ?array
    {
        if ($doc::TYPE !== 'invoice' || $doc->status !== 'sent' || $doc->balance <= 0) {
            return null;
        }
        if ($doc->canBePaidOnline()) {
            return ['url' => $doc->payUrl(), 'pay' => true];
        }

        return $doc->team?->canUse(Feature::Portal) ? ['url' => $doc->publicUrl(), 'pay' => false] : null;
    }

    /** @param array{url: string, pay: bool}|null $link */
    public static function render(Invoice $doc, array $business, ?string $logo, ?array $link = null, bool $guest = false)
    {
        return Pdf::loadView('invoices.print', [
            'invoice' => $doc,
            'business' => $business,
            'logo' => $logo,
            'taxLabels' => collect(config('taxes.codes'))->map(fn ($t) => $t['label']),
            'link' => $link,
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
