<?php

namespace App\Notifications;

use App\Models\Team;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the owner when Stripe couldn't take a paid plan payment (BillingWebhookController, invoice.payment_failed). */
class PaymentFailed extends Notification
{
    public function __construct(public Team $team, public string $updateUrl, public ?\DateTimeInterface $retryAt = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('We couldn’t take your InvoFlow payment')
            ->greeting('Your payment didn’t go through')
            ->line("The payment for {$this->team->name}’s paid plan was declined. This often happens when a card expires or is replaced.")
            ->line('Everything keeps working while we try again'.($this->retryAt ? ' on '.$this->retryAt->format('F j') : '').'. If the payment still fails, the team moves to the free plan. Nothing is deleted.');

        return $mail->action('Update your card', $this->updateUrl);
    }
}
