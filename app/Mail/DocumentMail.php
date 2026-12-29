<?php

namespace App\Mail;

use App\Models\Invoice;
use App\Models\InvoiceAttachment;
use App\Support\DocumentEmail;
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
use Illuminate\Support\Facades\Storage;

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
        [$message, $signOff] = DocumentEmail::split($this->body);
        $owed = ! $isEstimate && $doc->balance > 0;
        $late = DocumentEmail::daysLate($doc);
        $money = fn ($amount) => Money::format($amount, $doc->currency);
        $day = ($isEstimate ? $doc->valid_until : $doc->due_date)?->format('M j, Y');
        $amount = $money($isEstimate ? $doc->total : $doc->amountDueNow());

        return new Content(markdown: 'mail.document', text: 'mail.document-text', with: [
            'business' => $doc->team?->businessProfile() ?? ['name' => $doc->from_name],
            'lead' => $message, // not 'body': the property of that name would win
            'signOff' => $signOff,
            // Beside the subject in the inbox
            'preview' => $amount.($day ? ($isEstimate ? ", valid until {$day}" : ($late ? ', '.DocumentEmail::lateLabel($late) : " due {$day}")) : ''),
            'url' => $payable ? $doc->payUrl() : $doc->publicUrl(),
            'viewUrl' => $payable ? $doc->publicUrl() : null,
            'label' => $doc->label(),
            'number' => $doc->invoice_number,
            'amountLabel' => $isEstimate ? 'Total' : ($doc->deposit_due > 0 ? 'Deposit due now' : 'Amount due'),
            'amount' => $amount,
            // Why it isn't the total on the PDF
            'soFar' => $owed && $doc->amount_paid > 0 ? 'Total '.$money($doc->total).', '.$money($doc->amount_paid).' paid' : null,
            'howToPay' => $owed && ! $payable ? trim((string) $doc->terms) : '',
            'late' => $late ? DocumentEmail::lateLabel($late) : null,
            'later' => ! $isEstimate && $doc->deposit_due > 0 ? $money($doc->balance - $doc->deposit_due) : null,
            'attached' => $this->attachPdf,
            'dateLabel' => $isEstimate ? 'Valid until' : 'Due',
            'date' => $day,
            'button' => $isEstimate ? 'View and accept' : ($payable ? 'Pay '.$amount.' online' : 'View invoice'),
        ]);
    }

    public function attachments(): array
    {
        $files = $this->attachPdf
            ? [Attachment::fromData(fn () => InvoicePdf::output($this->doc->fresh() ?? $this->doc), InvoicePdf::filename($this->doc))->withMime('application/pdf')]
            : [];
        if ($this->reminder) {
            return $files; // the invoice's own files went with the invoice
        }

        // One removed since it was queued is left out
        return [...$files, ...$this->doc->attachments()->get()
            ->filter(fn (InvoiceAttachment $a) => Storage::disk('local')->exists($a->path))
            ->map(fn (InvoiceAttachment $a) => Attachment::fromStorageDisk('local', $a->path)->as($a->name))->all()];
    }
}
