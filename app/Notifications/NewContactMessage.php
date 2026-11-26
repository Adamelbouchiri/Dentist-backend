<?php

namespace App\Notifications;

use App\Models\ContactMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewContactMessage extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public ContactMessage $contactMessage) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $m = $this->contactMessage;

        return (new MailMessage)
            ->subject("New website message from {$m->name}")
            ->replyTo($m->email, $m->name)
            ->line("**From:** {$m->name} <{$m->email}>")
            ->line('**Phone:** '.($m->phone ?: '-'))
            ->line($m->message)
            ->action('Open the inbox', rtrim(config('app.frontend_url'), '/').'/admin/messages');
    }
}
