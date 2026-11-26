<?php

namespace App\Console\Commands;

use App\Models\Appointment;
use App\Notifications\AppointmentReminder;
use Illuminate\Console\Command;

class RemindAppointments extends Command
{
    protected $signature = 'appointments:remind';

    protected $description = 'Send 24h reminders (email / WhatsApp) for upcoming appointments';

    public function handle(): int
    {
        $from = now()->addHours(23);
        $to = now()->addHours(25);
        $sent = 0;

        // Narrow by date in SQL, then by exact start time in PHP (portable across SQLite/MySQL).
        Appointment::with('user.secondRegistration')
            ->whereIn('status', ['upcoming', 'scheduled', 'confirmed'])
            ->whereNull('reminded_at')
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->get()
            ->filter(fn (Appointment $a) => $a->startsAt()->between($from, $to))
            ->each(function (Appointment $a) use (&$sent) {
                $a->user?->notify(new AppointmentReminder($a));
                $a->update(['reminded_at' => now()]);
                $sent++;
            });

        $this->info("Sent {$sent} reminder(s).");

        return self::SUCCESS;
    }
}
