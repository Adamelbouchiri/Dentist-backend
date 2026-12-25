<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;

use App\Notifications\CustomResetPasswordNotification;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, HasApiTokens;

    public function sendPasswordResetNotification($token)
    {
        $url = config('app.frontend_url') . '/reset-password?' . http_build_query(['token' => $token, 'email' => $this->email]);
        $this->notify(new CustomResetPasswordNotification($url));
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'google_id',
        'facebook_id',
        'avatar',
        'second_registration_done',
        'email_reminders',
        'whatsapp_reminders',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'email_reminders' => 'boolean',
            'whatsapp_reminders' => 'boolean',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function reviews()
    {
        return $this->hasMany(Review::class);
    }

    /** Admin notes about this patient. */
    public function notes()
    {
        return $this->hasMany(PatientNote::class, 'user_id');
    }

    /** Phone number for WhatsApp reminders, from the onboarding form. */
    public function routeNotificationForWhatsApp(): ?string
    {
        return $this->secondRegistration?->phone;
    }

    public function appointments()
    {
        return $this->hasMany(Appointment::class);
    }

    public function secondRegistration()
    {
        return $this->hasOne(SecondRegistration::class);
    }

}
