<?php

namespace App\Mail;

use App\Models\Client;
use App\Support\BusinessDay;
use App\Support\ClientStatement;
use App\Support\DocumentEmail;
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
        [$message, $signOff] = DocumentEmail::split($this->body);
        $amount = ClientStatement::total($this->client);

        return new Content(markdown: 'mail.document', text: 'mail.document-text', with: [
            'business' => $this->client->team->businessProfile(),
            'lead' => $message, // not 'body': the property of that name would win
            'signOff' => $signOff,
            'preview' => "You owe {$amount}",
            'url' => $this->client->portalUrl(),
            'label' => 'Statement',
            'number' => BusinessDay::today()->format('M j, Y'),
            'amountLabel' => 'You owe',
            'amount' => $amount,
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
