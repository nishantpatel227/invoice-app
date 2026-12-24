<?php

namespace App\Notifications;

use App\Models\Estimate;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the owner, when a client accepts or declines an estimate from its link. */
class EstimateAnswered extends Notification implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Estimate $estimate, public string $decision, public ?string $comment = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $doc = $this->estimate;
        $client = $doc->billToName() ?: 'Your client';
        $accepted = $this->decision === 'accepted';

        $mail = (new MailMessage)
            ->subject("{$client} {$this->decision} {$doc->invoice_number}")
            ->greeting($accepted ? 'Your estimate was accepted' : 'Your estimate was declined')
            ->line(self::plain($client)." {$this->decision} {$doc->invoice_number} for ".Money::format($doc->total, $doc->currency).' '.$doc->currency.'.');

        if (filled($this->comment)) {
            $mail->line('They wrote: '.self::plain($this->comment));
        }

        return $mail
            ->line($accepted ? 'Open it to turn it into an invoice.' : 'Open it to change it or make a new one.')
            ->action('Open estimate', route('estimates.show', $doc));
    }

    /** Typed by someone outside the business: shown as typed, never as links or formatting. */
    private static function plain(string $text): string
    {
        return preg_replace('/([\\\\`*_{}\[\]()#+\-!|~])/', '\\\\$1', $text);
    }
}
