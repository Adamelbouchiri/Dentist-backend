<?php

namespace App\Notifications;

use App\Models\Appointment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Base for the patient-facing appointment emails. Queued so requests stay fast.
 */
abstract class AppointmentNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Appointment $appointment) {}

    abstract protected function subject(): string;

    abstract protected function intro(): string;

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $a = $this->appointment;

        $mail = (new MailMessage)
            ->subject($this->subject())
            ->greeting("Hello {$notifiable->name},")
            ->line($this->intro())
            ->line("**{$a->service}** with {$a->doctor}")
            ->line('Date: '.$a->date.' at '.substr($a->time, 0, 5));

        foreach ($this->extraLines() as $line) {
            $mail->line($line);
        }

        return $mail->action('View my appointments', rtrim(config('app.frontend_url'), '/').'/user/dashboard/appointments');
    }

    /** @return list<string> */
    protected function extraLines(): array
    {
        return [];
    }

    /** Plain text used by the WhatsApp channel. */
    public function toWhatsApp(object $notifiable): string
    {
        $a = $this->appointment;

        return $this->intro()."\n{$a->service} with {$a->doctor}\n{$a->date} at ".substr($a->time, 0, 5);
    }
}
