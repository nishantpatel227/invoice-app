<?php

namespace App\Support;

use App\Models\Client;
use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Everything a client still owes: their sent, unpaid invoices, added up per currency. */
class ClientStatement
{
    /** @return Collection<int|string, array{invoices: EloquentCollection<int, Invoice>, owed: float, overdue: float}> */
    public static function owed(Client $client): Collection
    {
        return Invoice::where('client_id', $client->id)->where('status', 'sent')->orderBy('due_date')->orderBy('id')->get()
            ->filter(fn (Invoice $i) => $i->balance > 0)
            ->groupBy(fn (Invoice $i) => $i->currency ?: 'CAD')
            ->map(fn (EloquentCollection $invoices) => [
                'invoices' => $invoices->values(),
                'owed' => round($invoices->sum('balance'), 2),
                'overdue' => round($invoices->where('display_status', 'overdue')->sum('balance'), 2),
            ]);
    }

    /** "$500.00 CAD and $40.00 USD" */
    public static function total(Client $client): string
    {
        return self::owed($client)->map(fn ($g, $currency) => Money::format($g['owed'], $currency)." {$currency}")->join(', ', ' and ') ?: 'Nothing';
    }

    public static function pdf(Client $client)
    {
        return Pdf::loadView('statements.print', [
            'client' => $client,
            'groups' => self::owed($client),
            'business' => $client->team->businessProfile(),
            'logo' => InvoicePdf::logo($client->team),
            'today' => BusinessDay::today(),
            'url' => $client->portalUrl(),
        ])->setPaper('letter');
    }

    public static function filename(Client $client): string
    {
        return 'statement-'.(Str::slug($client->name) ?: 'client').'-'.BusinessDay::today()->toDateString().'.pdf';
    }

    /** The email's wording, in the shape SendDocumentModal expects. */
    public static function emailDefaults(Client $client): array
    {
        $subject = "Statement from {$client->team->name}";
        $message = 'Hi '.($client->contact_person ?: $client->name).",\n\nHere is your statement. You owe ".self::total($client)." in total.\n\nIf you’ve already paid, thank you, and please ignore this.\n\nThank you,\n{$client->team->name}";

        return ['to' => $client->email, 'subject' => $subject, 'message' => $message, 'reminder_subject' => $subject, 'reminder_message' => $message];
    }
}
