<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class AdminSeeder extends Seeder
{
    /**
     * Create (or rotate the password of) the admin from ADMIN_EMAIL / ADMIN_PASSWORD.
     * Credentials must never be written in this file: the repository is public.
     */
    public function run(): void
    {
        $email = config('services.clinic.admin_email');
        $password = config('services.clinic.admin_password');

        if (! $email || ! $password) {
            $this->command?->warn('Admin not seeded: set ADMIN_EMAIL and ADMIN_PASSWORD in .env.');

            return;
        }

        if (strlen($password) < 12) {
            throw new \RuntimeException('ADMIN_PASSWORD must be at least 12 characters.');
        }

        $admin = User::firstOrNew(['email' => $email]);
        $admin->forceFill([
            'name' => $admin->name ?? config('services.clinic.admin_name'),
            'password' => $password, // hashed by the model cast
            'role' => 'admin',
            'email_verified_at' => $admin->email_verified_at ?? now(),
        ])->save();

        $admin->tokens()->delete();
    }
}
