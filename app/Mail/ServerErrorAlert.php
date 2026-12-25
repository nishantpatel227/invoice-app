<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To ALERT_EMAIL when the server fails (#160): the reference, where and what. Plain, for the people running InvoLeaf. */
class ServerErrorAlert extends Mailable
{
    /** @param  list<string>  $lines */
    public function __construct(public string $reference, public array $lines) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '['.config('app.name').'] Server error '.$this->reference);
    }

    public function content(): Content
    {
        return new Content(htmlString: '<pre style="font: 14px/1.5 ui-monospace, Menlo, monospace; white-space: pre-wrap">'.e(implode("\n", $this->lines)).'</pre>');
    }
}
