<?php

namespace App\Notifications;

use App\Models\TeamInvitation;
use App\Support\EmailText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TeamInvitationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    // Sent by the queue worker: a slow or failing mail service never breaks the request that sent it
    public bool $deleteWhenMissingModels = true;

    public function __construct(public TeamInvitation $invitation, public string $url) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $team = $this->invitation->team;
        $role = $this->invitation->role === 'accountant' ? 'an accountant' : 'a viewer';

        return (new MailMessage)
            ->subject("Join {$team->name} on InvoLeaf")
            ->greeting('You’re invited')
            ->line(EmailText::plain($team->owner->name).' invited you to '.EmailText::plain($team->name)." on InvoLeaf as {$role}.")
            ->line($this->invitation->role === 'accountant'
                ? 'You’ll be able to create, edit and send invoices and manage clients.'
                : 'You’ll be able to see invoices, clients and reports.')
            ->action('Accept invitation', $this->url)
            ->line('New to InvoLeaf? Create an account with this email address first, then open the link again. The link works for 7 days.');
    }
}
