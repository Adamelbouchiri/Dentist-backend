<?php

namespace App\Notifications;

class AppointmentRescheduled extends AppointmentNotification
{
    protected function subject(): string
    {
        return 'Your appointment has been rescheduled';
    }

    protected function intro(): string
    {
        return 'Your appointment has been moved. The new time is:';
    }
}
