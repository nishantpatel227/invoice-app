<?php

namespace App\Notifications;

use App\Enums\Feature;
use App\Models\Team;
use App\Support\EmailText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the owner, once the trial (or Pro given for free, plans:end-free-pro) has ended and the team is on the free plan (plans:send-trial-emails). */
class TrialEnded extends Notification implements ShouldQueue
{
    use Queueable;

    // Sent by the queue worker: a slow or failing mail service never breaks the request that sent it
    public bool $deleteWhenMissingModels = true;

    /** @param bool $gift Pro given for free has ended, rather than a trial */
    public function __construct(public Team $team, public bool $gift = false) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->gift ? 'Your free InvoLeaf Pro has ended' : 'Your InvoLeaf trial has ended')
            ->greeting('You’re on the free plan')
            ->line(($this->gift ? 'Free Pro' : 'The trial').' for '.EmailText::plain($this->team->name).' has ended. Your invoices, clients, estimates and payments are all still there.')
            ->line('You can keep making unlimited invoices and PDFs for free, with '.self::kept().'. Any others are kept, locked until you upgrade. Automatic reminders and recurring invoices have stopped, and teammates can’t open the team until you upgrade.')
            ->line('Upgrade any time to pick up where you left off: '.TrialEndingSoon::price().'.')
            ->action('See plans', route('pricing'));
    }

    /** "your 3 newest clients and newest product" */
    public static function kept(): string
    {
        [$clients, $products] = [Feature::Clients->freeLimit(), Feature::Products->freeLimit()];

        return "your {$clients} newest clients and ".($products === 1 ? 'newest product' : "{$products} newest products");
    }
}
