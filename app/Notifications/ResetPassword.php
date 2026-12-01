<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword as BaseResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

/** The standard password reset email, sent from the queue so the page does not wait for it. */
class ResetPassword extends BaseResetPassword implements ShouldQueue
{
    use Queueable;
}
