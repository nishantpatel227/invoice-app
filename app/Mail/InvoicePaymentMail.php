<?php

namespace App\Mail;

use App\Models\Invoice;
use App\Models\Payment;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Freeze the figures so later edits and payments cannot change a queued receipt. */
class InvoicePaymentMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public function __construct(public array $receipt, public bool $forOwner) {}

    public static function snapshot(Invoice $invoice, Payment $payment): array
    {
        $currency = $invoice->currency ?: 'CAD';
        $team = $invoice->team;

        return [
            'number' => $invoice->invoice_number,
            'business' => $team->name,
            // The client's receipt comes from the business, and a reply reaches it (as DocumentMail does)
            'replyTo' => $team->business_email ?: $team->owner?->email,
            'profile' => $team->businessProfile(), // the client's email is in the business's layout
            'invoiceUrl' => route('invoices.show', $invoice), // the owner opens it in the app
            'publicUrl' => $invoice->publicUrl(), // the client opens their copy
            'customer' => $invoice->billToName() ?: 'Customer',
            'receiptNumber' => 'RCT-'.$payment->id,
            'date' => $payment->paid_at->format('M j, Y'),
            'currency' => $currency,
            'amount' => Money::format($payment->amount, $currency),
            'total' => Money::format($invoice->total, $currency),
            'balance' => Money::format($invoice->balance, $currency),
            'paid' => $invoice->status === 'paid',
        ];
    }

    public function envelope(): Envelope
    {
        $r = $this->receipt;
        $label = $this->forOwner ? 'Payment received' : 'Payment receipt';

        // One subject style (#146): "Label: details", as reminders and other emails
        $subject = "{$label}: ".Money::label($r['amount'], $r['currency'])." for {$r['number']}";
        if ($this->forOwner) {
            return new Envelope(subject: $subject); // InvoLeaf telling the owner
        }
        $replyTo = $r['replyTo'] ?? null; // receipts queued before this was kept have none

        return new Envelope(
            from: new Address(config('mail.from.address'), $r['business'] ?: config('mail.from.name')),
            replyTo: $replyTo ? [new Address($replyTo, $r['business'])] : [],
            subject: $subject,
        );
    }

    public function content(): Content
    {
        // Receipts queued before these were kept fall back to the business name and no button
        return new Content(markdown: 'mail.receipt', text: 'mail.receipt-text', with: $this->receipt + [
            'owner' => $this->forOwner,
            'profile' => $this->receipt['profile'] ?? ['name' => $this->receipt['business']],
            'invoiceUrl' => $this->receipt['invoiceUrl'] ?? null,
            'publicUrl' => $this->receipt['publicUrl'] ?? null,
        ]);
    }

    public function pdfBytes(): string
    {
        return Pdf::loadView('receipts.print', $this->receipt)->setPaper('letter')->output();
    }

    public function attachments(): array
    {
        return $this->forOwner ? [] : [
            Attachment::fromData(fn () => $this->pdfBytes(), $this->receipt['receiptNumber'].'.pdf')->withMime('application/pdf'),
        ];
    }
}
