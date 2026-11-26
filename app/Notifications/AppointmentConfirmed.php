<?php

namespace App\Notifications;

class AppointmentConfirmed extends AppointmentNotification
{
    protected function subject(): string
    {
        return 'Your appointment is confirmed';
    }

    protected function intro(): string
    {
        return 'Thank you for booking with us. Your appointment is confirmed:';
    }

    protected function extraLines(): array
    {
        return $this->appointment->payment_status === 'paid'
            ? ['Payment received: $'.$this->appointment->price.'.']
            : ['You will pay at the clinic.'];
    }
}
