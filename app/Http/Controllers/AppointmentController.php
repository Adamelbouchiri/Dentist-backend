<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Review;
use App\Notifications\AppointmentCancelled;
use App\Notifications\AppointmentConfirmed;
use App\Notifications\AppointmentRescheduled;
use App\Support\Booking;
use App\Support\StripePayments;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

class AppointmentController extends Controller implements HasMiddleware
{

    public static function middleware()
    {
        return [
            new Middleware('auth:sanctum'),
        ];
    }

    /**
     * The signed-in patient's own appointments (admins use /admin/appointments).
     */
    public function index(Request $request)
    {
        return $this->userAppointments($request);
    }

    public function userAppointments(Request $request)
    {
        // Fallback for a missed/late webhook: confirm pending card payments with Stripe.
        $request->user()->appointments()
            ->where('payment_status', 'pending')
            ->whereNotNull('payment_intent_id')
            ->where('created_at', '>=', now()->subDay())
            ->limit(5)
            ->get()
            ->each(fn (Appointment $a) => StripePayments::sync($a));

        return $request->user()->appointments()
            ->with('review:id,appointment_id,rating,comment,approved')
            ->orderByDesc('date')
            ->orderByDesc('time')
            ->get();
    }

    /**
     * Pay-in-person booking (and the legacy "paid in browser" fallback).
     */
    public function store(Request $request)
    {
        $field = $request->validate([
            'service_id' => 'nullable|integer|exists:services,id',
            'doctor_id' => 'nullable|integer|exists:doctors,id',
            'service' => 'required|string',
            'price' => 'required|integer',
            'doctor' => 'required|string',
            'date' => 'required|date_format:Y-m-d|after_or_equal:today',
            'time' => 'required|date_format:H:i',
            'status' => 'sometimes|string',
            'payment_status' => 'sometimes|string',
        ]);

        // Never trust status / payment state from the browser: a patient could otherwise
        // book as "paid" without paying, or as "completed" to post a review.
        // Card payments go through /appointments/checkout + the Stripe webhook.
        $field['status'] = 'upcoming';
        $field['payment_status'] = 'pay_in_person';

        $field = $this->attachCatalogue($field);

        $appointment = Booking::write(fn () => $request->user()->appointments()->create($field));

        $request->user()->notify(new AppointmentConfirmed($appointment));

        return [
            'message' => 'Appointment created successfully',
            'appointment' => $appointment,
        ];
    }

    /**
     * Card booking: create a pending appointment + PaymentIntent. The Stripe
     * webhook marks it paid, so a closed tab can't lose a paid booking.
     */
    public function checkout(Request $request)
    {
        $field = $request->validate([
            'service_id' => 'nullable|integer|exists:services,id',
            'doctor_id' => 'nullable|integer|exists:doctors,id',
            'service' => 'required_without:service_id|nullable|string',
            'doctor' => 'required_without:doctor_id|nullable|string',
            'price' => 'nullable|integer',
            'date' => 'required|date_format:Y-m-d|after_or_equal:today',
            'time' => 'required|date_format:H:i',
        ]);

        $field = $this->attachCatalogue($field);

        if (empty($field['service_id'])) {
            throw ValidationException::withMessages(['service' => 'Please choose a service.']);
        }

        // Never trust the client price: attachCatalogue() set it from the services table.
        $appointment = Booking::write(fn () => $request->user()->appointments()->create([
            ...$field,
            'status' => 'pending',
            'payment_status' => 'pending',
        ]));

        try {
            $intent = $this->stripe()->paymentIntents->create([
                'amount' => $appointment->price * 100,
                'currency' => config('services.stripe.currency'),
                'payment_method_types' => ['card'],
                'receipt_email' => $request->user()->email,
                'metadata' => ['appointment_id' => $appointment->id],
            ]);
        } catch (\Throwable $e) {
            $appointment->delete(); // free the slot again
            report($e);

            return response()->json(['message' => 'Payment could not be started. Please try again.'], 502);
        }

        $appointment->update(['payment_intent_id' => $intent->id]);

        return [
            'appointment' => $appointment->fresh(),
            'client_secret' => $intent->client_secret,
        ];
    }

    public function cancel(Request $request, Appointment $appointment)
    {
        Gate::authorize('modify', $appointment);

        $request->validate(['reason' => 'nullable|string|max:255']);

        $this->ensureChangeable($appointment);

        if ($appointment->payment_status === 'paid' && $appointment->payment_intent_id) {
            try {
                $this->stripe()->refunds->create(['payment_intent' => $appointment->payment_intent_id]);
            } catch (ApiErrorException $e) {
                report($e);
                throw ValidationException::withMessages([
                    'status' => 'We could not refund this payment automatically. Please contact the clinic.',
                ]);
            }
            $appointment->payment_status = 'refunded';
        }

        $appointment->fill([
            'status' => 'cancelled',
            'cancel_reason' => $request->input('reason'),
        ])->save();

        $request->user()->notify(new AppointmentCancelled($appointment));

        return $appointment->load('review');
    }

    public function reschedule(Request $request, Appointment $appointment)
    {
        Gate::authorize('modify', $appointment);

        $data = $request->validate([
            'date' => 'required|date_format:Y-m-d|after_or_equal:today',
            'time' => 'required|date_format:H:i',
        ]);

        $this->ensureChangeable($appointment);

        Booking::assertBookable($appointment->doctorModel, $data['date'], $data['time'], $appointment->id);

        Booking::write(fn () => $appointment->update([...$data, 'reminded_at' => null]));

        $request->user()->notify(new AppointmentRescheduled($appointment));

        return $appointment->load('review');
    }

    public function review(Request $request, Appointment $appointment)
    {
        Gate::authorize('modify', $appointment);

        $data = $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'comment' => 'required|string|max:1000',
        ]);

        if ($appointment->status !== 'completed') {
            throw ValidationException::withMessages(['rating' => 'You can review an appointment once it is completed.']);
        }

        if ($appointment->review()->exists()) {
            throw ValidationException::withMessages(['rating' => 'You have already reviewed this appointment.']);
        }

        $review = Review::create([
            ...$data,
            'user_id' => $request->user()->id,
            'appointment_id' => $appointment->id,
            'approved' => false,
        ]);

        return response()->json($review->only(['id', 'rating', 'comment', 'approved']), 201);
    }

    public function show(Appointment $appointment)
    {
        Gate::authorize('modify', $appointment);

        return $appointment->load('review:id,appointment_id,rating,comment,approved');
    }

    /**
     * Patients may only remove cancelled appointments from their list; active ones
     * must go through cancel (24h rule + refund).
     */
    public function destroy(Appointment $appointment)
    {
        Gate::authorize('modify', $appointment);

        if ($appointment->status !== 'cancelled') {
            throw ValidationException::withMessages([
                'status' => 'Only cancelled appointments can be deleted. Please cancel it first.',
            ]);
        }

        $appointment->delete();

        return ["message" => "Appointment deleted successfully"];
    }

    /**
     * Resolve doctor/service (by id or by name), run the availability check
     * and fill in ids, display names and the server-side price.
     */
    private function attachCatalogue(array $field): array
    {
        $doctor = Booking::resolveDoctor($field['doctor_id'] ?? null, $field['doctor'] ?? null);
        $service = Booking::resolveService($field['service_id'] ?? null, $field['service'] ?? null);

        Booking::assertBookable($doctor, $field['date'], $field['time']);

        if ($doctor) {
            $field['doctor_id'] = $doctor->id;
            $field['doctor'] = $doctor->name;
        }
        if ($service) {
            $field['service_id'] = $service->id;
            $field['service'] = $service->name;
            $field['price'] = $service->price;
        }

        return $field;
    }

    private function ensureChangeable(Appointment $appointment): void
    {
        if (! Booking::changeableByPatient($appointment)) {
            throw ValidationException::withMessages([
                'status' => 'This appointment can no longer be changed online. Please call the clinic.',
            ]);
        }
    }

    private function stripe(): StripeClient
    {
        return new StripeClient(config('services.stripe.secret'));
    }
}
