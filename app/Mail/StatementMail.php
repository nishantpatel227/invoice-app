<?php

namespace App\Mail;

use App\Models\Client;
use App\Support\BusinessDay;
use App\Support\ClientStatement;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Everything a client owes, emailed with the PDF and a link to their own page. */
class StatementMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Client $client, public string $subjectLine, public string $body, public bool $attachPdf = true) {}

    public function envelope(): Envelope
    {
        $team = $this->client->team;
        $replyTo = $team->business_email ?: $team->owner?->email;

        return new Envelope(
            from: new Address(config('mail.from.address'), $team->name),
            replyTo: $replyTo ? [new Address($replyTo, $team->name)] : [],
            subject: $this->subjectLine,
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.document', with: [
            'business' => $this->client->team->businessProfile(),
            'body' => $this->body,
            'url' => $this->client->portalUrl(),
            'label' => 'Statement',
            'number' => BusinessDay::today()->format('M j, Y'),
            'amountLabel' => 'You owe',
            'amount' => ClientStatement::total($this->client),
            'date' => null,
            'button' => 'View your invoices',
            'attached' => $this->attachPdf,
        ]);
    }

    public function attachments(): array
    {
        return $this->attachPdf
            ? [Attachment::fromData(fn () => ClientStatement::pdf($this->client)->output(), ClientStatement::filename($this->client))->withMime('application/pdf')]
            : [];
    }
}
