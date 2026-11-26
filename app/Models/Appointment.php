<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Appointment extends Model
{
    /** @use HasFactory<\Database\Factories\AppointmentFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'doctor_id',
        'service_id',
        'service',
        'price',
        'doctor',
        'date',
        'time',
        'status',
        'payment_status',
        'cancel_reason',
        'payment_intent_id',
        'reminded_at',
    ];

    protected $hidden = ['slot_key'];

    protected $casts = [
        'reminded_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Normalise date/time and keep the unique slot_key in sync, so two
        // active appointments can never share the same doctor + date + time.
        static::saving(function (Appointment $a) {
            if ($a->date) {
                $a->date = Carbon::parse($a->date)->format('Y-m-d');
            }
            if ($a->time) {
                $a->time = substr($a->time, 0, 5);
            }

            $a->slot_key = $a->status === 'cancelled' || ! $a->doctor_id || ! $a->date || ! $a->time
                ? null
                : "{$a->doctor_id}|{$a->date}|{$a->time}";
        });
    }

    public function startsAt(): Carbon
    {
        return Carbon::parse($this->date.' '.substr($this->time, 0, 5));
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function doctorModel()
    {
        return $this->belongsTo(Doctor::class, 'doctor_id');
    }

    public function serviceModel()
    {
        return $this->belongsTo(Service::class, 'service_id');
    }

    public function review()
    {
        return $this->hasOne(Review::class);
    }
}
