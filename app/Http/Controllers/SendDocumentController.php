<?php

namespace App\Http\Controllers;

use App\Mail\DocumentMail;
use App\Models\Estimate;
use App\Models\Invoice;
use App\Models\InvoiceReminder;
use App\Support\BusinessDay;
use App\Support\EmailQuota;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/** Email an invoice, estimate or reminder to the client. Queued, so the page answers straight away. */
class SendDocumentController extends Controller
{
    public const UNVERIFIED = 'Confirm your email address before sending: open the link we emailed you, or use Resend link in the banner at the top.';

    public function invoice(Request $request, Invoice $invoice)
    {
        return $this->send($request, $invoice);
    }

    public function estimate(Request $request, Estimate $estimate)
    {
        return $this->send($request, $estimate);
    }

    private function send(Request $request, Invoice $doc)
    {
        Gate::authorize('update', $doc);

        // Clients only hear from people who proved their address: keeps throwaway sign-ups from sending from our domain
        if (! $request->user()->hasVerifiedEmail()) {
            throw ValidationException::withMessages(['to' => self::UNVERIFIED]);
        }

        $data = $request->validate([
            'to' => 'required|email|max:255',
            'cc' => 'nullable|email|max:255',
            'subject' => 'required|string|max:255',
            'message' => 'required|string|max:5000',
            'attach_pdf' => 'boolean',
            'reminder' => 'boolean',
        ]);
        $reminder = $request->boolean('reminder') && $doc::TYPE === 'invoice';
        EmailQuota::takeOrFail($doc->team, filled($data['cc'] ?? null) ? 2 : 1);

        if ($doc->status === 'draft') {
            $doc->update(['status' => 'sent', 'sent_at' => now()]);
        }

        Mail::to($data['to'])
            ->cc(array_filter([$data['cc'] ?? null]))
            ->queue(new DocumentMail($doc, $data['subject'], $data['message'], $request->boolean('attach_pdf', true), $reminder));

        if ($reminder && $doc->due_date) {
            InvoiceReminder::firstOrCreate(
                ['invoice_id' => $doc->id, 'days_overdue' => max(0, (int) $doc->due_date->diffInDays(BusinessDay::today()))],
                ['sent_at' => now()],
            );
        }

        activity($doc::TYPE)->performedOn($doc)->causedBy($request->user())->event($reminder ? 'reminded' : 'emailed')
            ->withProperties(['to' => $data['to']])
            ->log(($reminder ? 'sent a reminder for ' : 'emailed ')."{$doc->invoice_number} to {$data['to']}");

        $this->toast($reminder ? "Reminder queued for {$data['to']}." : "{$doc->invoice_number} queued for {$data['to']}.");

        return back();
    }
}
