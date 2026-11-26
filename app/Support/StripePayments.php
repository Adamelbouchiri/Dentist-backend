<?php

namespace App\Support;

use App\Models\Appointment;
use App\Notifications\AppointmentCancelled;
use App\Notifications\AppointmentConfirmed;
use Illuminate\Database\UniqueConstraintViolationException;
use Stripe\StripeClient;

/**
 * Single place that turns a Stripe PaymentIntent state into appointment state.
 * Used by the webhook, and as a fallback when the webhook is missed
 * (e.g. local dev without `stripe listen`) so a paid booking is never lost.
 */
class StripePayments
{
    public static function client(): StripeClient
    {
        return new StripeClient(config('services.stripe.secret'));
    }

    /**
     * Ask Stripe for the current intent status and apply it.
     * Returns the Stripe status, or null if Stripe couldn't be reached.
     */
    public static function sync(Appointment $appointment): ?string
    {
        if (! $appointment->payment_intent_id || $appointment->payment_status !== 'pending') {
            return null;
        }

        try {
            $status = self::client()->paymentIntents->retrieve($appointment->payment_intent_id)->status;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        if ($status === 'succeeded') {
            self::markPaid($appointment);
        } elseif ($status === 'canceled' && $appointment->status === 'pending') {
            $appointment->update(['status' => 'cancelled', 'cancel_reason' => 'Payment cancelled.']);
        }

        return $status;
    }

    /** Idempotent: safe to call from both the webhook and sync(). */
    public static function markPaid(Appointment $appointment): void
    {
        $appointment->refresh();

        if ($appointment->payment_status === 'paid') {
            return;
        }

        try {
            $appointment->update(['payment_status' => 'paid', 'status' => 'upcoming']);
            $appointment->user?->notify(new AppointmentConfirmed($appointment));
        } catch (UniqueConstraintViolationException) {
            // Paid after the hold expired and someone else took the slot meanwhile: refund.
            $appointment->refresh();
            self::client()->refunds->create(['payment_intent' => $appointment->payment_intent_id]);
            $appointment->update([
                'status' => 'cancelled',
                'payment_status' => 'refunded',
                'cancel_reason' => 'Time slot was no longer available - payment refunded.',
            ]);
            $appointment->user?->notify(new AppointmentCancelled($appointment));
        }
    }
}
