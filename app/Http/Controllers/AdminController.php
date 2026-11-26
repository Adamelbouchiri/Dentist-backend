<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\User;
use App\Notifications\AppointmentUpdated;
use App\Support\Booking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AdminController extends Controller
{
    public function index(Request $request)
    {
        $query = Appointment::query();

        //Filter: today, week, month
        if ($request->has('filter')) {
            switch ($request->filter) {
                case 'today':
                    $query->whereDate('date', now()->toDateString());
                break;

                case 'week':
                    $query->whereBetween('date', [now()->startOfWeek(), now()->endOfWeek()]);
                break;

                case 'month':
                    $query->whereMonth('date', now()->month)
                    ->whereYear('date', now()->year);
                break;
            }
        }

        if ($request->has('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($request->has('search')) {
            $query->whereHas('user', function ($q) use ($request) {
                $q->whereRaw('LOWER(name) LIKE ?', ['%' . strtolower($request->search) . '%']);
            });
        }

        $appointments = $query->with('user') // include relationships if needed
            ->orderBy('date', 'asc')
            ->paginate(20);

        return response()->json($appointments);
    }

    public function indexUsers(Request $request)
    {
        $query = User::query();

        if ($request->has('search')) {
            $query->where(function ($q) use ($request) {
                $q->whereRaw('LOWER(name) LIKE ?', ['%' . strtolower($request->search) . '%'])
                ->orWhereRaw('LOWER(email) LIKE ?', ['%' . strtolower($request->search) . '%']);
            });
        }

        $users = $query->with("secondRegistration")
            ->orderBy('created_at', 'asc')
            ->paginate(20);

        return response()->json($users);
    }

    public function updateAppointment(Request $request, $id)
    {
        Gate::authorize('modify-appointment');

        $data = $request->validate([
            'status' => 'sometimes|string|in:pending,scheduled,upcoming,confirmed,completed,cancelled',
            'date' => 'sometimes|date_format:Y-m-d',
            'time' => 'sometimes|date_format:H:i',
            'doctor_id' => 'sometimes|nullable|integer|exists:doctors,id',
            'doctor' => 'sometimes|string|max:120',
        ]);

        $appointment = Appointment::findOrFail($id);

        if (array_key_exists('doctor_id', $data) && $data['doctor_id']) {
            $data['doctor'] = Doctor::find($data['doctor_id'])->name;
        } elseif (isset($data['doctor']) && ! array_key_exists('doctor_id', $data)) {
            $data['doctor_id'] = Doctor::where('name', $data['doctor'])->value('id');
        }

        if (isset($data['time']) && $data['time'] === substr((string) $appointment->time, 0, 5)) {
            unset($data['time']); // MySQL returns "10:00:00" - don't treat as a move
        }

        $appointment->fill($data);
        $moved = $appointment->isDirty(['date', 'time', 'doctor_id']);
        $changed = $appointment->isDirty();

        // Admins may book outside working hours, but never on top of another patient.
        if ($moved && $appointment->status !== 'cancelled') {
            Booking::assertBookable($appointment->doctorModel()->first(), $appointment->date, $appointment->time, $appointment->id, enforceHours: false);
            $appointment->reminded_at = null;
        }

        Booking::write(fn () => $appointment->save());

        if ($changed && $appointment->user) {
            $appointment->user->notify(new AppointmentUpdated($appointment));
        }

        return $appointment->load('user');
    }

    public function destroyAppointment(Request $request, $id)
    {
        Gate::authorize('modify-appointment');

        $appointment = Appointment::find($id);
        $appointment->delete();
    }

    public function destroyUser(Request $request, $id)
    {
        Gate::authorize('modify-appointment');

        $user = User::find($id);
        $user->delete();
    }
}
