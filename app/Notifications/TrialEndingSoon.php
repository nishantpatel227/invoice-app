<?php

namespace App\Notifications;

use App\Models\Team;
use App\Support\EmailText;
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
        // Calendar days to the end date, so the count agrees with the date in the email
        $ends = $this->team->trial_ends_at->timezone(config('app.timezone'));
        $days = (int) now()->startOfDay()->diffInDays($ends->copy()->startOfDay());
        $date = $ends->format('M j, Y');

        return (new MailMessage)
            ->subject($days > 0 ? "Your InvoLeaf trial ends in {$days} ".str('day')->plural($days) : 'Your InvoLeaf trial ends today')
            ->greeting("Your trial ends on {$date}")
            ->line(EmailText::plain($this->team->name)." has had every paid feature for free. On {$date} it moves to the free plan.")
            ->line('**Nothing is deleted.** You can keep making unlimited invoices and PDFs, and email up to 10 invoices a day, for free, with '.TrialEnded::kept().'. More clients and products, estimates, unlimited emailing, online payments, recurring invoices, reminders, reports and teammates need Pro.')
            ->line('Pro is '.self::price().', for up to '.config('plans.plans.paid.seats').' people.')
            ->action('See plans', route('pricing'));
    }

    public static function price(): string
    {
        $p = config('plans.prices');

        return '$'.number_format((float) $p['monthly'], 2).' a month or $'.number_format((float) $p['yearly'], 0).' a year ('.config('plans.currency').')';
    }
}
