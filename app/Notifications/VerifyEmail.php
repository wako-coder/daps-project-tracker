<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail as BaseVerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

/** The standard verification email, sent from the queue so the page does not wait for it. */
class VerifyEmail extends BaseVerifyEmail implements ShouldQueue
{
    use Queueable;
}
