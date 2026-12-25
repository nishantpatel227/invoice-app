<?php

namespace App\Notifications;

use App\Support\UserAgent;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewDeviceSignIn extends Notification implements ShouldQueue
{
    use Queueable;

    // Sent by the queue worker: a slow or failing mail service never breaks the request that sent it
    public bool $deleteWhenMissingModels = true;

    public function __construct(public ?string $userAgent, public ?string $ip, public ?string $method) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $device = UserAgent::describe($this->userAgent)['label'];
        $how = match ($this->method) {
            'passkey' => ' with a passkey',
            'google' => ' with Google',
            'microsoft' => ' with Microsoft',
            default => '',
        };

        return (new MailMessage)
            ->subject('New sign-in to your InvoLeaf account')
            ->greeting('New sign-in')
            ->line("Someone signed in to your account{$how} from a device we haven’t seen before:")
            ->line("**{$device}** · IP {$this->ip} · ".now()->timezone(config('app.timezone'))->format('M j, Y g:i A T'))
            ->line('If this was you, there’s nothing to do.')
            ->action('Review your devices', route('profile.edit').'#devices')
            ->line('If it wasn’t you, change your password and sign out the devices you don’t recognize.');
    }
}
