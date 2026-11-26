<?php

namespace App\Notifications;

class AppointmentUpdated extends AppointmentNotification
{
    protected function subject(): string
    {
        return 'Your appointment has been updated';
    }

    protected function intro(): string
    {
        return 'The clinic has updated your appointment. Here are the current details:';
    }

    protected function extraLines(): array
    {
        return ['Status: '.ucfirst($this->appointment->status).'.'];
    }
}
