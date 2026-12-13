<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

/** Laravel's password reset message, sent by the queue so a mail service problem never fails the request. */
class QueuedResetPassword extends ResetPassword implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;
}
