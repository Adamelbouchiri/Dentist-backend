<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Doctor extends Model
{
    protected $fillable = ['name', 'speciality', 'rating', 'image', 'working_hours', 'days_off', 'active'];

    protected $casts = [
        'working_hours' => 'array',
        'days_off' => 'array',
        'active' => 'boolean',
        'rating' => 'float',
    ];

    protected $appends = ['image_url'];

    public const DEFAULT_HOURS = [
        'mon' => [['09:30', '12:30'], ['14:00', '16:30']],
        'tue' => [['09:30', '12:30'], ['14:00', '16:30']],
        'wed' => [['09:30', '12:30'], ['14:00', '16:30']],
        'thu' => [['09:30', '12:30'], ['14:00', '16:30']],
        'fri' => [['09:30', '12:30'], ['14:00', '16:30']],
        'sat' => [['09:30', '12:30']],
        'sun' => [],
    ];

    public function getImageUrlAttribute(): ?string
    {
        return self::publicUrl($this->image);
    }

    /**
     * Stored file name -> storage URL. Absolute URLs and frontend paths ("/images/x.jpg") are returned as-is.
     */
    public static function publicUrl(?string $file): ?string
    {
        if (! $file) {
            return null;
        }

        if (str_starts_with($file, 'http') || str_starts_with($file, '/')) {
            return $file;
        }

        return asset('storage/images/'.$file);
    }

    public function appointments()
    {
        return $this->hasMany(Appointment::class);
    }
}
