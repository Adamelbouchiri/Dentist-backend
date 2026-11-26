<?php

namespace Database\Seeders;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Service;
use Illuminate\Database\Seeder;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Seeds the doctors and services that used to live in the frontend's src/data/clinic.js,
 * then backfills doctor_id / service_id / slot_key on existing appointments.
 * Safe to run more than once: php artisan db:seed --class=CatalogueSeeder
 */
class CatalogueSeeder extends Seeder
{
    public function run(): void
    {
        $services = [
            ['general', 'General Checkups', 'Routine checkups, cleanings and preventive care to keep your teeth and gums healthy all year round.', 150, '45 min'],
            ['whitening', 'Teeth Whitening', 'Professional, safe and fast whitening treatments that brighten your smile by several shades in one visit.', 300, '60 min'],
            ['braces', 'Braces/Invisalign', 'Straighten your teeth with traditional braces or clear Invisalign aligners — discreet, effective, custom-fitted.', 2500, 'Consultation'],
            ['emergency', 'Emergency Dentistry', 'Same-day appointments for toothaches, broken teeth or dental injuries — fast relief when you need it most.', 200, 'Same day'],
            ['cosmetic', 'Cosmetic Dentistry', 'Smile makeovers with veneers, bonding and contouring to enhance your teeth and boost your confidence.', 800, '90 min'],
        ];

        foreach ($services as $i => [$slug, $name, $description, $price, $duration]) {
            Service::updateOrCreate(['slug' => $slug], [
                'name' => $name,
                'description' => $description,
                'price' => $price,
                'duration' => $duration,
                'icon' => '/images/services-icon-'.($i + 1).'.png', // served by the frontend
                'active' => true,
                'sort' => $i,
            ]);
        }

        // Same ids as the frontend's static list, so cached bookings keep matching.
        $doctors = [
            1 => ['Dr. Cris Waxon', 'General Dentist', 4.9],
            2 => ['Dr. Tayler Smith', 'Orthodontist', 4.8],
            3 => ['Dr. John Doe', 'General Dentist', 4.8],
        ];

        foreach ($doctors as $id => [$name, $speciality, $rating]) {
            $doctor = Doctor::find($id) ?? (new Doctor)->forceFill(['id' => $id]);
            $doctor->fill([
                'name' => $name,
                'speciality' => $speciality,
                'rating' => $rating,
                'image' => "/images/doctor-{$id}.jpg",
                'active' => true,
            ]);
            $doctor->working_hours ??= Doctor::DEFAULT_HOURS;
            $doctor->days_off ??= [];
            $doctor->save();
        }

        $this->backfillAppointments();
    }

    private function backfillAppointments(): void
    {
        foreach (Service::all() as $service) {
            Appointment::whereNull('service_id')->where('service', $service->name)->update(['service_id' => $service->id]);
        }
        foreach (Doctor::all() as $doctor) {
            Appointment::whereNull('doctor_id')->where('doctor', $doctor->name)->update(['doctor_id' => $doctor->id]);
        }

        // Populate slot_key for active appointments (the model hook computes it on save).
        $conflicts = 0;
        Appointment::whereNotNull('doctor_id')->whereNull('slot_key')->where('status', '!=', 'cancelled')
            ->orderBy('id')
            ->each(function (Appointment $a) use (&$conflicts) {
                try {
                    $a->save();
                } catch (UniqueConstraintViolationException) {
                    $conflicts++; // an older double booking - leave it for the admin to resolve
                }
            });

        if ($conflicts) {
            $this->command?->warn("{$conflicts} existing appointment(s) double-booked the same doctor/time; left without slot_key.");
        }
    }
}
