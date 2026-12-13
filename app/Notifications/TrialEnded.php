<?php

namespace App\Notifications;

use App\Models\Team;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the owner, once the trial has ended and the team is on the free plan (plans:send-trial-emails). */
class TrialEnded extends Notification implements ShouldQueue
{
    use Queueable;

    // Sent by the queue worker: a slow or failing mail service never breaks the request that sent it
    public bool $deleteWhenMissingModels = true;

    public function __construct(public Team $team) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your InvoFlow trial has ended')
            ->greeting('You’re on the free plan')
            ->line("The trial for {$this->team->name} has ended. Your invoices, clients, estimates and payments are all still there.")
            ->line('You can keep making unlimited invoices and PDFs for free. Automatic reminders and recurring invoices have stopped, and teammates can’t open the team until you upgrade.')
            ->line('Upgrade any time to pick up where you left off: '.TrialEndingSoon::price().'.')
            ->action('See plans', route('pricing'));
    }
}
