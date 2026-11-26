<?php

namespace App\Notifications;

class AppointmentCancelled extends AppointmentNotification
{
    protected function subject(): string
    {
        return 'Your appointment has been cancelled';
    }

    protected function intro(): string
    {
        return 'Your appointment has been cancelled:';
    }

    protected function extraLines(): array
    {
        return $this->appointment->payment_status === 'refunded'
            ? ['A full refund of $'.$this->appointment->price.' has been issued to your card. It can take 5-10 business days to appear.']
            : [];
    }
}
