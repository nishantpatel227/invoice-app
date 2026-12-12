<?php

namespace App\Mail;

use App\Models\Invoice;
use App\Support\InvoicePdf;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** An invoice or estimate (or an overdue reminder) emailed to the client: a message, a secure link, and the PDF. */
class DocumentMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public Invoice $doc,
        public string $subjectLine,
        public string $body,
        public bool $attachPdf = true,
        public bool $reminder = false,
    ) {}

    public function envelope(): Envelope
    {
        $team = $this->doc->team;
        $replyTo = $team?->business_email ?: $team?->owner?->email;

        return new Envelope(
            from: new Address(config('mail.from.address'), $team?->name ?: config('mail.from.name')),
            replyTo: $replyTo ? [new Address($replyTo, $team->name)] : [],
            subject: $this->subjectLine,
        );
    }

    public function content(): Content
    {
        $doc = $this->doc;
        $isEstimate = $doc::TYPE === 'estimate';
        // Payable by card: the button goes straight to the stable pay link, with the invoice page as a text link
        $payable = $doc->canBePaidOnline();

        return new Content(markdown: 'mail.document', with: [
            'business' => $doc->team?->businessProfile() ?? ['name' => $doc->from_name],
            'body' => $this->body,
            'url' => $payable ? $doc->payUrl() : $doc->publicUrl(),
            'viewUrl' => $payable ? $doc->publicUrl() : null,
            'label' => $doc->label(),
            'number' => $doc->invoice_number,
            'amountLabel' => $isEstimate ? 'Total' : 'Amount due',
            'amount' => Money::format($isEstimate ? $doc->total : $doc->balance, $doc->currency),
            'dateLabel' => $isEstimate ? 'Valid until' : 'Due',
            'date' => ($isEstimate ? $doc->valid_until : $doc->due_date)?->format('M j, Y'),
            'button' => $isEstimate ? 'View and accept' : ($payable ? 'Pay '.Money::format($doc->balance, $doc->currency).' online' : 'View invoice'),
        ]);
    }

    public function attachments(): array
    {
        return $this->attachPdf
            ? [Attachment::fromData(fn () => InvoicePdf::output($this->doc->fresh() ?? $this->doc), InvoicePdf::filename($this->doc))->withMime('application/pdf')]
            : [];
    }
}
