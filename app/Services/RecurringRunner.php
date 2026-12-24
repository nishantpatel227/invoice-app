<?php

namespace App\Services;

use App\Mail\DocumentMail;
use App\Models\Invoice;
use App\Models\RecurringProfile;
use App\Support\DocumentEmail;
use App\Support\EmailQuota;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** Makes the next invoice from a recurring profile, and emails it when the profile says so. */
class RecurringRunner
{
    public function __construct(private InvoiceWriter $writer) {}

    /** The template saved from an invoice: what gets copied each time. */
    public static function templateFrom(Invoice $invoice): array
    {
        $invoice->loadMissing('items');

        return [
            'from_name' => $invoice->from_name,
            'payment_terms' => $invoice->payment_terms,
            'po_number' => $invoice->po_number,
            'discount' => $invoice->discount,
            'discount_type' => $invoice->discount_type ?? 'percent',
            'shipping' => $invoice->shipping,
            'tax_percent' => $invoice->tax_percent,
            'tax_name' => $invoice->tax_name,
            'quantity_label' => $invoice->quantity_label,
            'notes' => $invoice->notes,
            'terms' => $invoice->terms,
            'terms_days' => $invoice->date && $invoice->due_date ? (int) $invoice->date->diffInDays($invoice->due_date) : ($invoice->team?->default_terms_days ?? 14),
            'items' => $invoice->items->map(fn ($i) => $i->only('description', 'quantity', 'rate', 'tax_code', 'product_id'))->all(),
        ];
    }

    public function run(RecurringProfile $profile, ?CarbonImmutable $on = null): ?Invoice
    {
        $on ??= CarbonImmutable::parse($profile->next_run_on);
        $owner = $profile->user ?? $profile->team->owner;
        if (! $owner || ! $profile->client || $profile->client->trashed()) {
            $profile->update(['is_active' => false]);

            return null;
        }

        // Auto-send only once the team owner confirmed their email address, and while the team is under its daily
        // email limit; otherwise it waits as a draft
        $wantsEmail = $profile->auto_send && filled($profile->client->email);
        $unconfirmed = $wantsEmail && ! $profile->team->owner?->hasVerifiedEmail();
        $email = $wantsEmail && ! $unconfirmed && EmailQuota::take($profile->team);

        $invoice = DB::transaction(function () use ($profile, $on, $owner, $wantsEmail, $unconfirmed, $email) {
            $t = $profile->template;
            // Make the invoice in the profile's team, whatever team its creator is looking at today
            $owner = (clone $owner)->forceFill(['current_team_id' => $profile->team_id]);

            $invoice = $this->writer->create(Invoice::class, $owner, [
                ...collect($t)->except('terms_days', 'items')->all(),
                'client_id' => $profile->client_id,
                'invoice_number' => Invoice::nextNumberFor($profile->team_id),
                'date' => $on->toDateString(),
                'due_date' => $on->addDays((int) ($t['terms_days'] ?? 14))->toDateString(),
                'status' => $email ? 'sent' : 'draft',
                'items' => $t['items'] ?? [],
            ]);
            $invoice->forceFill(['recurring_profile_id' => $profile->id])->saveQuietly();

            // From the schedule, not from $on: making one early doesn't move the later ones
            $next = CarbonImmutable::parse($profile->next_run_on);
            do {
                $next = $profile->nextDateAfter($next);
            } while ($next->lte($on));
            $profile->forceFill([
                'next_run_on' => $next,
                'last_invoice_id' => $invoice->id,
                'invoices_created' => $profile->invoices_created + 1,
                'is_active' => ! $profile->ends_on || $next->lte($profile->ends_on),
            ])->save();

            activity('invoice')->performedOn($invoice)->event('recurring')->withProperties(['actor' => config('app.name')])
                ->log("created {$invoice->invoice_number} from a recurring schedule");
            if ($profile->auto_send && ! $email) {
                $why = match (true) {
                    ! $wantsEmail => 'the client has no email address',
                    $unconfirmed => 'the team owner hasn’t confirmed their email address',
                    default => 'the daily email limit was reached',
                };
                activity('invoice')->performedOn($invoice)->event('recurring')->withProperties(['actor' => config('app.name')])
                    ->log("kept {$invoice->invoice_number} as a draft: {$why}");
            }

            return $invoice;
        });

        if ($email) {
            $mail = DocumentEmail::defaults($invoice);
            Mail::to($profile->client->email)->queue(new DocumentMail($invoice, $mail['subject'], $mail['message']));
            activity('invoice')->performedOn($invoice)->event('emailed')->withProperties(['to' => $profile->client->email, 'actor' => config('app.name')])
                ->log("emailed {$invoice->invoice_number} to {$profile->client->email}");
        }

        return $invoice;
    }
}
