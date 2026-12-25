<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\User as ProviderUser;
use Laravel\Socialite\Facades\Socialite;

/**
 * Google / Facebook sign-in for a separate frontend.
 *
 * 1. The browser creates a random `nonce`, keeps it, and opens /auth/{provider}/redirect?nonce=...
 * 2. The provider calls back with our single-use `state`.
 * 3. The frontend receives a one-time `code` (never the API token) and posts it
 *    with its nonce to /auth/exchange. A code from another browser is refused.
 */
class OAuthController extends Controller
{
    public function redirect(Request $request, string $provider)
    {
        $data = $request->validate(['nonce' => 'required|string|min:32|max:128']);

        $state = Str::random(40);
        Cache::put("oauth-state:$state", ['provider' => $provider, 'nonce' => $data['nonce']], now()->addMinutes(10));

        $driver = Socialite::driver($provider)->stateless();

        if ($provider === 'facebook') {
            $driver->scopes(['email']);
        }

        return $driver->with(['state' => $state])->redirect();
    }

    public function callback(Request $request, string $provider)
    {
        $state = $request->query('state');
        $saved = is_string($state) ? Cache::pull("oauth-state:$state") : null;

        if (! $saved || $saved['provider'] !== $provider) {
            return $this->toFrontend($provider, ['error' => 'invalid_state']);
        }

        if (! $request->filled('code')) {
            return $this->toFrontend($provider, ['error' => 'cancelled']);
        }

        try {
            $providerUser = Socialite::driver($provider)->stateless()->user();
        } catch (\Throwable $e) {
            report($e);

            return $this->toFrontend($provider, ['error' => 'provider_failed']);
        }

        $user = $this->resolveUser($provider, $providerUser);

        if (is_string($user)) {
            return $this->toFrontend($provider, ['error' => $user]);
        }

        $code = Str::random(64);
        Cache::put("oauth-code:$code", ['user_id' => $user->id, 'nonce' => $saved['nonce']], now()->addMinute());

        return $this->toFrontend($provider, ['code' => $code]);
    }

    public function exchange(Request $request)
    {
        $data = $request->validate([
            'code' => 'required|string|size:64',
            'nonce' => 'required|string|max:128',
        ]);

        $saved = Cache::pull("oauth-code:{$data['code']}");
        $user = $saved && hash_equals($saved['nonce'], $data['nonce']) ? User::find($saved['user_id']) : null;

        if (! $user) {
            return response()->json(['message' => 'This sign-in link is invalid or has expired. Please try again.'], 422);
        }

        return ['token' => $user->createToken('auth_token')->plainTextToken, 'user' => $user];
    }

    /** @return User|string the user, or an error code for the frontend */
    private function resolveUser(string $provider, ProviderUser $profile): User|string
    {
        $idColumn = "{$provider}_id";

        if ($user = User::where($idColumn, $profile->getId())->first()) {
            return $user;
        }

        $email = $profile->getEmail();
        // Google says whether it verified the email. Facebook does not.
        $verified = $provider === 'google'
            && filter_var($profile->user['email_verified'] ?? false, FILTER_VALIDATE_BOOL);

        $existing = $email ? User::where('email', $email)->first() : null;

        if ($existing) {
            // Only link when the provider proves the mailbox is theirs, and never to an admin.
            if (! $verified || $existing->isAdmin()) {
                return 'account_exists';
            }

            return DB::transaction(function () use ($existing, $idColumn, $profile) {
                if (! $existing->email_verified_at) {
                    // Nobody ever proved they owned this email, so whoever created the
                    // account may be a stranger: remove every way they could still get in.
                    $existing->tokens()->delete();
                    $existing->forceFill([
                        'password' => null,
                        'google_id' => null,
                        'facebook_id' => null,
                        'whatsapp_reminders' => false,       // the phone may be theirs too
                        'second_registration_done' => false, // ask the owner to confirm the form
                    ]);
                }

                $existing->forceFill([
                    $idColumn => $profile->getId(),
                    'avatar' => $existing->avatar ?? $profile->getAvatar(),
                    'email_verified_at' => $existing->email_verified_at ?? now(),
                ])->save();

                return $existing;
            });
        }

        $user = new User;
        $user->forceFill([
            'name' => $profile->getName() ?: 'Patient',
            'email' => $email,
            $idColumn => $profile->getId(),
            'avatar' => $profile->getAvatar(),
            'email_verified_at' => $verified ? now() : null,
        ])->save();

        return $user->refresh();
    }

    private function toFrontend(string $provider, array $query): RedirectResponse
    {
        return redirect()->away(rtrim(config('app.frontend_url'), '/')."/{$provider}-auth-success?".http_build_query($query));
    }
}
