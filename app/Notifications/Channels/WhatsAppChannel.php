<?php

namespace App\Notifications\Channels;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends WhatsApp messages through Twilio's REST API.
 * Production WhatsApp requires an approved message template on the Twilio sender.
 */
class WhatsAppChannel
{
    public static function configured(): bool
    {
        return filled(config('services.twilio.sid'))
            && filled(config('services.twilio.token'))
            && filled(config('services.twilio.whatsapp_from'));
    }

    public function send(object $notifiable, Notification $notification): void
    {
        $phone = $notifiable->routeNotificationFor('whatsApp', $notification);
        $phone = $phone ? preg_replace('/[^\d+]/', '', $phone) : null;

        if (! self::configured() || ! $phone || ! method_exists($notification, 'toWhatsApp')) {
            return;
        }

        $sid = config('services.twilio.sid');

        $response = Http::asForm()
            ->withBasicAuth($sid, config('services.twilio.token'))
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", [
                'From' => config('services.twilio.whatsapp_from'),
                'To' => 'whatsapp:'.$phone,
                'Body' => $notification->toWhatsApp($notifiable),
            ]);

        if ($response->failed()) {
            Log::warning('WhatsApp reminder failed', ['status' => $response->status(), 'body' => $response->body()]);
        }
    }
}
