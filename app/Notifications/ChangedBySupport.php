<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells someone that support changed how they sign in, so a trick played on support doesn't go unnoticed. */
class ChangedBySupport extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $what) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('A change to your InvoLeaf account')
            ->greeting('We changed your account')
            ->line($this->what)
            ->line('If you didn’t ask for this, write to '.config('app.contact_email').' straight away.');
    }
}
