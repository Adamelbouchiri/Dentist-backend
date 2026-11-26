<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Doctor;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class DoctorController extends Controller
{
    public function index()
    {
        return Doctor::orderBy('id')->get();
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['working_hours'] ??= Doctor::DEFAULT_HOURS;

        return response()->json(Doctor::create($data), 201);
    }

    public function update(Request $request, Doctor $doctor)
    {
        $doctor->update($this->validated($request));

        return $doctor->fresh();
    }

    public function destroy(Doctor $doctor)
    {
        $doctor->delete();

        return response()->noContent();
    }

    private function validated(Request $request): array
    {
        if (! $request->hasFile('image')) {
            $request->request->remove('image');
        }

        // Multipart sends working_hours / days_off as JSON strings.
        foreach (['working_hours', 'days_off'] as $key) {
            if (is_string($request->input($key))) {
                $request->merge([$key => json_decode($request->input($key), true)]);
            }
        }

        $data = $request->validate([
            'name' => 'required|string|max:120',
            'speciality' => 'required|string|max:120',
            'rating' => 'sometimes|numeric|min:0|max:5',
            'active' => 'sometimes|boolean',
            'working_hours' => 'nullable|array',
            'working_hours.*' => 'array',
            'working_hours.*.*' => 'array|size:2',
            'working_hours.*.*.*' => 'date_format:H:i',
            'days_off' => 'nullable|array',
            'days_off.*' => 'date_format:Y-m-d',
            'image' => 'nullable|image|max:4096',
        ]);

        if (isset($data['working_hours'])) {
            $allowed = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
            foreach ($data['working_hours'] as $day => $ranges) {
                if (! in_array($day, $allowed, true)) {
                    throw ValidationException::withMessages(['working_hours' => "Unknown day \"{$day}\". Use mon..sun."]);
                }
                foreach ($ranges as [$from, $to]) {
                    if ($from >= $to) {
                        throw ValidationException::withMessages(['working_hours' => "On {$day}, {$from} must be before {$to}."]);
                    }
                }
            }
        }

        if (array_key_exists('days_off', $data)) {
            $data['days_off'] = array_values(array_unique($data['days_off'] ?? []));
        }

        if ($request->hasFile('image')) {
            $data['image'] = basename($request->file('image')->store('images', 'public'));
        }

        return $data;
    }
}
