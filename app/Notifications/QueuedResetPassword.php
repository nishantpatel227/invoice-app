<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/** The password reset message in InvoLeaf's words, sent by the queue so a mail service problem never fails the request. */
class QueuedResetPassword extends ResetPassword implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    protected function buildMailMessage($url): MailMessage
    {
        $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject('Reset your '.config('app.name').' password')
            ->greeting('Reset your password')
            ->line('Someone asked to reset the password for your '.config('app.name').' account. If it was you, choose a new one here.')
            ->action('Choose a new password', $url)
            ->line("The link works for {$minutes} minutes. If you didn’t ask for this, ignore this email and your password stays the same.");
    }
}
