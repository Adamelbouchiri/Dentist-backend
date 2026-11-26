<?php

namespace App\Http\Controllers;

use App\Models\Doctor;
use App\Models\Service;

/** Public catalogue read by the homepage and booking page. */
class CatalogueController extends Controller
{
    public function services()
    {
        return Service::where('active', true)
            ->orderBy('sort')
            ->orderBy('id')
            ->get()
            ->map->only(['id', 'slug', 'name', 'description', 'price', 'duration', 'icon_url']);
    }

    public function doctors()
    {
        return Doctor::where('active', true)
            ->orderBy('id')
            ->get()
            ->map->only(['id', 'name', 'speciality', 'rating', 'image_url', 'working_hours', 'days_off']);
    }
}
