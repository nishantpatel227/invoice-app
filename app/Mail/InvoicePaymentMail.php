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

        $subject = $label.' · '.$r['number'].' · '.$r['amount'].' '.$r['currency'];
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
        return new Content(view: 'mail.invoice-payment', with: $this->receipt + ['owner' => $this->forOwner, 'pdf' => false]);
    }

    public function pdfBytes(): string
    {
        return Pdf::loadView('mail.invoice-payment', $this->receipt + ['owner' => false, 'pdf' => true])->setPaper('letter')->output();
    }

    public function attachments(): array
    {
        return $this->forOwner ? [] : [
            Attachment::fromData(fn () => $this->pdfBytes(), $this->receipt['receiptNumber'].'.pdf')->withMime('application/pdf'),
        ];
    }
}
