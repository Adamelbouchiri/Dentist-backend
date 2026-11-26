<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ServiceController extends Controller
{
    public function index()
    {
        return Service::orderBy('sort')->orderBy('id')->get();
    }

    public function store(Request $request)
    {
        return response()->json(Service::create($this->validated($request)), 201);
    }

    public function update(Request $request, Service $service)
    {
        $service->update($this->validated($request, $service));

        return $service->fresh();
    }

    public function destroy(Service $service)
    {
        $service->delete();

        return response()->noContent();
    }

    private function validated(Request $request, ?Service $service = null): array
    {
        // The admin form re-sends the current icon URL as text when no new file is chosen.
        if (! $request->hasFile('icon')) {
            $request->request->remove('icon');
        }

        $data = $request->validate([
            'name' => 'required|string|max:120',
            'slug' => ['required', 'alpha_dash', 'max:60', Rule::unique('services', 'slug')->ignore($service?->id)],
            'description' => 'nullable|string|max:2000',
            'price' => 'required|integer|min:0',
            'duration' => 'nullable|string|max:60',
            'active' => 'sometimes|boolean',
            'sort' => 'sometimes|integer|min:0|max:65535',
            'icon' => 'nullable|image|max:4096',
        ]);

        if ($request->hasFile('icon')) {
            $data['icon'] = basename($request->file('icon')->store('images', 'public'));
        }

        return $data;
    }
}
