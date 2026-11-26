<?php

namespace App\Notifications;

use App\Notifications\Channels\WhatsAppChannel;

class AppointmentReminder extends AppointmentNotification
{
    public function via(object $notifiable): array
    {
        return array_values(array_filter([
            $notifiable->email_reminders ? 'mail' : null,
            $notifiable->whatsapp_reminders && WhatsAppChannel::configured() ? WhatsAppChannel::class : null,
        ]));
    }

    protected function subject(): string
    {
        return 'Reminder: your appointment tomorrow';
    }

    protected function intro(): string
    {
        return 'This is a friendly reminder of your appointment tomorrow:';
    }
}
