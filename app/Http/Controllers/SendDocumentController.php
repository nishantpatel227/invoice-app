<?php

namespace App\Http\Controllers;

use App\Mail\DocumentMail;
use App\Mail\StatementMail;
use App\Models\Client;
use App\Models\Estimate;
use App\Models\Invoice;
use App\Models\InvoiceReminder;
use App\Support\BusinessDay;
use App\Support\EmailQuota;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/** Email an invoice, estimate, reminder or statement to the client. Queued, so the page answers straight away. */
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

        $data = $this->message($request);
        $reminder = $request->boolean('reminder') && $doc::TYPE === 'invoice';
        $addresses = filled($data['cc'] ?? null) ? 2 : 1;
        // Invoices: every plan, Free up to its daily cap (#158). Estimates are Pro, so the route checks the plan.
        $doc::TYPE === 'invoice' ? EmailQuota::takeInvoiceOrFail($doc->team, $addresses) : EmailQuota::takeOrFail($doc->team, $addresses);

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

    /** Everything a client owes, with the PDF. */
    public function statement(Request $request, Client $client)
    {
        Gate::authorize('update', $client);
        $data = $this->message($request);
        EmailQuota::takeOrFail($client->team, filled($data['cc'] ?? null) ? 2 : 1);

        Mail::to($data['to'])
            ->cc(array_filter([$data['cc'] ?? null]))
            ->queue(new StatementMail($client, $data['subject'], $data['message'], $request->boolean('attach_pdf', true)));
        activity('client')->performedOn($client)->causedBy($request->user())->event('emailed')
            ->withProperties(['to' => $data['to']])->log("emailed a statement to {$data['to']}");
        $this->toast("Statement queued for {$data['to']}.");

        return back();
    }

    private function message(Request $request): array
    {
        // Clients only hear from people who proved their address: keeps throwaway sign-ups from sending from our domain
        if (! $request->user()->hasVerifiedEmail()) {
            throw ValidationException::withMessages(['to' => self::UNVERIFIED]);
        }

        return $request->validate([
            'to' => 'required|email|max:255',
            'cc' => 'nullable|email|max:255',
            'subject' => 'required|string|max:255',
            'message' => 'required|string|max:5000',
            'attach_pdf' => 'boolean',
            'reminder' => 'boolean',
        ]);
    }
}
