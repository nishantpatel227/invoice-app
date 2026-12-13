<?php

namespace App\Notifications;

use App\Models\Team;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the owner, a few days before the 30-day trial ends (plans:send-trial-emails). */
class TrialEndingSoon extends Notification implements ShouldQueue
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
        $days = max(1, (int) ceil(now()->diffInDays($this->team->trial_ends_at)));
        $date = $this->team->trial_ends_at->timezone(config('app.timezone'))->format('F j');

        return (new MailMessage)
            ->subject("Your InvoFlow trial ends in {$days} ".str('day')->plural($days))
            ->greeting("Your trial ends on {$date}")
            ->line("{$this->team->name} has had every paid feature for free. On {$date} it moves to the free plan.")
            ->line('**Nothing is deleted.** You can keep making unlimited invoices and PDFs for free. Saved clients, estimates, emailing, online payments, recurring invoices, reminders, reports and teammates need the paid plan.')
            ->line('The paid plan is '.self::price().', for up to '.config('plans.plans.paid.seats').' people.')
            ->action('See plans', route('pricing'));
    }

    public static function price(): string
    {
        $p = config('plans.prices');

        return '$'.number_format((float) $p['monthly'], 2).' a month or $'.number_format((float) $p['yearly'], 0).' a year ('.config('plans.currency').')';
    }
}
