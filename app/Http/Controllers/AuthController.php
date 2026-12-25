<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /** Valid bcrypt hash of a random string: keeps timing equal when the email is unknown. */
    private const DUMMY_HASH = '$2y$12$2NIVF5S1HMGYBoL38pOOxuKxp8HFNgzIlJRU/M.hd/IEimJx0.GYC';

    public function register(Request $request) {

        $field = $request->validate([
            'name' => 'required|max:255',
            'email' => 'required|email|unique:users',
            'password' => 'required|confirmed|min:8',
        ]);

        $user = User::create($field);

        $token = $user->createToken($request->name);

        return [
            'token' => $token->plainTextToken,
            'user' => $user
        ];
    }

    public function login(Request $request) {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::where('email', $request->email)->first();

        // Same answer for an unknown email and a wrong password.
        $valid = Hash::check($request->password, $user?->password ?? self::DUMMY_HASH);

        if (! $user || ! $user->password || ! $valid) {
            return response([
                'message' => 'The provided credentials are incorrect.',
            ], 401);
        }

        $token = $user->createToken($user->name);

        return [
            'token' => $token->plainTextToken,
            'user' => $user
        ];
    }

    public function logout(Request $request) {

        $request->user()->tokens()->delete();

        return [
            'message' => 'Logged out successfully'
        ];
    }
}
