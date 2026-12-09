<?php

namespace App\Listeners;

use Illuminate\Mail\Events\MessageSending;
use Illuminate\Notifications\Events\NotificationSending;

class SuppressDemoEmail
{
    public function handle(MessageSending|NotificationSending $event): ?bool
    {
        if (config('demo.no_email') && ($event instanceof MessageSending || $event->channel === 'mail')) {
            return false;
        }

        return null;
    }
}
