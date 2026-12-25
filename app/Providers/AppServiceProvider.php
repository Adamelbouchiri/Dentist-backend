<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('modify-appointment', function (User $user) {
            return $user->role === 'admin';
        });

        $email = fn (Request $request) => Str::lower((string) (is_string($request->input('email')) ? $request->input('email') : ''));

        // Per email + IP stops guessing one account; per IP stops trying many accounts.
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by('login|'.$email($request).'|'.$request->ip()),
            Limit::perMinute(20)->by('login|'.$request->ip()),
        ]);

        RateLimiter::for('register', fn (Request $request) => Limit::perMinute(5)->by('register|'.$request->ip()));

        RateLimiter::for('password-reset', fn (Request $request) => [
            Limit::perMinute(3)->by('reset|'.$email($request)),
            Limit::perMinute(10)->by('reset|'.$request->ip()),
        ]);

        RateLimiter::for('oauth', fn (Request $request) => Limit::perMinute(20)->by('oauth|'.$request->ip()));

        RateLimiter::for('password-change', fn (Request $request) => Limit::perMinute(5)->by('password|'.$request->user()?->id));
    }
}
