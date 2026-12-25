<?php

use App\Models\Appointment;
use App\Support\StripePayments;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// 24h reminders (email / WhatsApp per user preferences).
Schedule::command('appointments:remind')->hourly()->withoutOverlapping();

// Remove expired API tokens.
Schedule::command('sanctum:prune-expired --hours=24')->daily();

// Free slots held by abandoned card payments (checkout started > 30 min ago, never paid).
Schedule::call(function () {
    Appointment::where('status', 'pending')
        ->where('payment_status', 'pending')
        ->whereNotNull('payment_intent_id')
        ->where('created_at', '<', now()->subMinutes(30))
        ->get()
        ->each(function (Appointment $a) {
            // Check with Stripe first: the webhook may have been missed for a paid booking.
            $status = StripePayments::sync($a);

            if ($status === null || in_array($status, ['succeeded', 'processing', 'canceled'], true)) {
                return; // paid, still settling, already handled, or Stripe unreachable - retry next run
            }

            try {
                // Cancel the intent so the card can't be charged after the slot is released.
                StripePayments::client()->paymentIntents->cancel($a->payment_intent_id);
            } catch (\Throwable $e) {
                report($e);

                return;
            }
            $a->update(['status' => 'cancelled', 'cancel_reason' => 'Payment not completed.']);
        });
})->name('release-abandoned-checkouts')->everyFiveMinutes()->withoutOverlapping();
