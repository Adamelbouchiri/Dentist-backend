<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Support\StripePayments;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Stripe\Webhook;

class StripeWebhookController extends Controller
{
    public function __invoke(Request $request)
    {
        $secret = config('services.stripe.webhook_secret');

        if (! $secret) {
            Log::error('Stripe webhook called but STRIPE_WEBHOOK_SECRET is not set.');

            return response('Webhook not configured', 500);
        }

        try {
            $event = Webhook::constructEvent($request->getContent(), (string) $request->header('Stripe-Signature'), $secret);
        } catch (\Throwable) {
            return response('Invalid signature', 400);
        }

        $intent = $event->data->object;
        $appointment = Appointment::where('payment_intent_id', $intent->id ?? null)->first();

        if (! $appointment) {
            return response('OK');
        }

        match ($event->type) {
            'payment_intent.succeeded' => StripePayments::markPaid($appointment),
            // A declined card can be retried with the same intent, so payment_failed
            // leaves the booking pending; the 30-minute cleanup frees it if abandoned.
            'payment_intent.canceled' => $appointment->status === 'pending'
                ? $appointment->update(['status' => 'cancelled'])
                : null,
            default => null,
        };

        return response('OK');
    }
}
