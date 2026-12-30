<?php

namespace App\Notifications;

use App\Models\Team;
use App\Support\EmailText;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/** To the owner when a Pro plan payment went through (BillingWebhookController, invoice.paid with money taken). */
class PaymentReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    /** @param array<string, mixed> $receipt StripeBilling::toReceipt() */
    public function __construct(public Team $team, public array $receipt) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $r = $this->receipt;
        $amount = Money::format($r['amountPaid'], $r['currency']);
        $date = fn ($d) => $d ? Carbon::parse($d)->format('M j, Y') : null;
        $mail = (new MailMessage)
            ->subject("Payment received: {$amount} for InvoLeaf")
            ->greeting('Thanks, your payment went through')
            ->line('We received '.Money::label($amount, $r['currency']).' for '.EmailText::plain($this->team->name).'’s Pro plan ('.($r['interval'] === 'year' ? 'yearly' : 'monthly').').');

        if ($r['periodStart'] && $r['periodEnd']) {
            $mail->line('It covers '.$date($r['periodStart']).' to '.$date($r['periodEnd']).'.');
        }

        return $mail->action('View your receipt', route('billing.receipt', $r['id']));
    }
}
