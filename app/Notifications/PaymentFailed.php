<?php

namespace App\Notifications;

use App\Models\Team;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the owner when Paddle couldn't take a subscription payment. Sent by the billing webhooks (#39). */
class PaymentFailed extends Notification
{
    public function __construct(public Team $team, public string $updateUrl, public ?\DateTimeInterface $graceEndsAt = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('We couldn’t take your InvoFlow payment')
            ->greeting('Your payment didn’t go through')
            ->line("The payment for {$this->team->name}’s paid plan was declined. This often happens when a card expires or is replaced.");

        if ($this->graceEndsAt) {
            $mail->line('Everything keeps working until '.$this->graceEndsAt->format('F j').'. After that the team moves to the free plan. Nothing is deleted.');
        }

        return $mail->action('Update your payment method', $this->updateUrl);
    }
}
