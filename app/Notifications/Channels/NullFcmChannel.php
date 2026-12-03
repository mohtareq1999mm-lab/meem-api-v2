<?php

namespace App\Notifications\Channels;

use Illuminate\Notifications\Notification;

/**
 * Placeholder driver for the `fcm` notification channel (owner decision, T7 option أ).
 *
 * Legacy sends admin notifications over `database`, `fcm` and `broadcast`. The FCM push channel belongs to the
 * Notifications module, which v2 has not built yet, so the driver is bound to this no-op here
 * (AppServiceProvider::boot()). When the module lands it registers its own driver under the same name and this
 * class goes away; nothing else changes.
 */
class NullFcmChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        // Intentionally does nothing: no push infrastructure in v2 yet.
    }
}
