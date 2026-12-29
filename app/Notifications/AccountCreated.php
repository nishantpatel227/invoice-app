<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To someone whose account was made for them in the admin area: choose a password and sign in. */
class AccountCreated extends Notification implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public function __construct(#[\SensitiveParameter] public string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject('Your InvoLeaf account is ready')
            ->greeting('Your account is ready')
            ->line('We set up an InvoLeaf account for you, to make and send invoices. Choose a password to start.')
            ->action('Choose a password', route('password.reset', ['token' => $this->token, 'email' => $notifiable->email]))
            ->line("The link works for {$minutes} minutes. After that, use “Forgot password” on the sign-in page to get a new one.");
    }
}
