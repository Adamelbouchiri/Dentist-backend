<?php

namespace App\Http\Controllers;

use App\Models\Doctor;
use App\Support\Booking;
use Illuminate\Http\Request;

class AvailabilityController extends Controller
{
    public function __invoke(Request $request)
    {
        $data = $request->validate([
            'doctor_id' => 'required|integer|exists:doctors,id',
            'date' => 'required|date_format:Y-m-d',
        ]);

        $doctor = Doctor::findOrFail($data['doctor_id']);
        $day = Booking::slotsFor($doctor, $data['date']);

        return [
            'date' => $data['date'],
            'doctor_id' => $doctor->id,
            'closed' => $day['closed'],
            'slots' => $day['slots'],
            'booked' => Booking::bookedFor($doctor->id, $data['date']),
        ];
    }
}
