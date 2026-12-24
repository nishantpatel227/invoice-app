<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/** The "confirm your email" message in InvoLeaf's words, sent by the queue so a mail service problem never fails signing up. */
class QueuedVerifyEmail extends VerifyEmail implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    protected function buildMailMessage($url): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirm your email address')
            ->greeting('Confirm your email address')
            ->line('Tap the button so we know this address is yours. It’s where your invoices, receipts and sign-in alerts go.')
            ->action('Confirm email address', $url)
            ->line('If you didn’t create an '.config('app.name').' account, ignore this email.');
    }
}
