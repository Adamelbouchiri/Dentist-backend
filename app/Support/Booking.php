<?php

namespace App\Support;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Service;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Availability + double-booking protection shared by patient booking,
 * checkout, reschedule and admin moves.
 */
class Booking
{
    public const SLOT_TAKEN = 'This time slot has just been booked. Please choose another.';

    public const SLOT_MINUTES = 30;

    /**
     * @return array{closed: bool, slots: list<string>}
     */
    public static function slotsFor(Doctor $doctor, string $date): array
    {
        $day = Carbon::parse($date);
        $ranges = ($doctor->working_hours ?? [])[strtolower($day->format('D'))] ?? [];
        $closed = empty($ranges) || in_array($day->format('Y-m-d'), $doctor->days_off ?? [], true);

        $slots = [];
        foreach ($closed ? [] : $ranges as $range) {
            [$from, $to] = $range;
            $end = Carbon::parse("{$date} {$to}");
            for ($t = Carbon::parse("{$date} {$from}"); $t->lt($end); $t->addMinutes(self::SLOT_MINUTES)) {
                $slots[] = $t->format('H:i');
            }
        }

        return ['closed' => $closed, 'slots' => $slots];
    }

    /** Times already taken for a doctor on a date (anything not cancelled). */
    public static function bookedFor(int $doctorId, string $date, ?int $ignoreId = null): array
    {
        return Appointment::where('doctor_id', $doctorId)
            ->whereDate('date', $date)
            ->where('status', '!=', 'cancelled')
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->pluck('time')
            ->map(fn ($t) => substr($t, 0, 5))
            ->values()
            ->all();
    }

    /**
     * Throws a 422 when the doctor isn't working then or the slot is taken.
     * $enforceHours=false lets admins place appointments outside working hours.
     */
    public static function assertBookable(?Doctor $doctor, string $date, string $time, ?int $ignoreId = null, bool $enforceHours = true): void
    {
        $time = substr($time, 0, 5);

        if ($enforceHours) {
            if (Carbon::parse("{$date} {$time}")->isPast()) {
                throw ValidationException::withMessages(['time' => 'Please choose a time in the future.']);
            }
        }

        if (! $doctor) {
            return; // legacy free-text doctor - nothing to check against
        }

        if ($enforceHours) {
            $day = self::slotsFor($doctor, $date);
            if ($day['closed']) {
                throw ValidationException::withMessages(['date' => 'The clinic is closed for this doctor on that day. Please choose another date.']);
            }
            if (! in_array($time, $day['slots'], true)) {
                throw ValidationException::withMessages(['time' => 'Please choose one of the available time slots.']);
            }
        }

        if (in_array($time, self::bookedFor($doctor->id, $date, $ignoreId), true)) {
            throw ValidationException::withMessages(['time' => self::SLOT_TAKEN]);
        }
    }

    /**
     * Run a write inside a transaction; turn a slot_key collision into a 422 on `time`.
     *
     * @template T
     * @param  Closure(): T  $write
     * @return T
     */
    public static function write(Closure $write)
    {
        try {
            return DB::transaction($write);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['time' => self::SLOT_TAKEN]);
        }
    }

    /** Find the doctor by id, falling back to the stored display name. */
    public static function resolveDoctor(?int $id, ?string $name): ?Doctor
    {
        if ($id) {
            return Doctor::find($id);
        }

        return $name ? Doctor::where('name', $name)->first() : null;
    }

    public static function resolveService(?int $id, ?string $name): ?Service
    {
        if ($id) {
            return Service::find($id);
        }

        return $name ? Service::where('name', $name)->first() : null;
    }

    /** True if the appointment can still be changed online by the patient (>= 24h away). */
    public static function changeableByPatient(Appointment $appointment): bool
    {
        return ! in_array($appointment->status, ['completed', 'cancelled'], true)
            && now()->diffInHours($appointment->startsAt(), false) >= 24;
    }
}
