<?php

namespace App\Notifications;

use App\Models\Team;
use App\Support\EmailText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the owner when Stripe couldn't take a Pro plan payment (BillingWebhookController, invoice.payment_failed). */
class PaymentFailed extends Notification implements ShouldQueue
{
    use Queueable;

    // Sent by the queue worker: a slow or failing mail service never breaks the request that sent it
    public bool $deleteWhenMissingModels = true;

    public function __construct(public Team $team, public string $updateUrl, public ?\DateTimeInterface $retryAt = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('We couldn’t take your InvoLeaf payment')
            ->greeting('Your payment didn’t go through')
            ->line('The payment for '.EmailText::plain($this->team->name).'’s Pro plan was declined. This often happens when a card expires or is replaced.')
            ->line('Everything keeps working while we try again'.($this->retryAt ? ' on '.$this->retryAt->format('M j, Y') : '').'. If the payment still fails, the team moves to the free plan. Nothing is deleted.');

        return $mail->action('Update your card', $this->updateUrl);
    }
}
