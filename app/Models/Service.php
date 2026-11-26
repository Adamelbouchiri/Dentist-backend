<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Service extends Model
{
    protected $fillable = ['slug', 'name', 'description', 'price', 'duration', 'icon', 'active', 'sort'];

    protected $casts = [
        'active' => 'boolean',
        'price' => 'integer',
        'sort' => 'integer',
    ];

    protected $appends = ['icon_url'];

    public function getIconUrlAttribute(): ?string
    {
        return Doctor::publicUrl($this->icon);
    }

    public function appointments()
    {
        return $this->hasMany(Appointment::class);
    }
}
