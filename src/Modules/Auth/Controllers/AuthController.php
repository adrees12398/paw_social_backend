<?php

namespace Modules\Auth\Controllers;

use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Modules\Users\Models\User;

class AuthController
{
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'display_name' => ['required', 'string', 'min:2', 'max:60'],
            'username' => ['required', 'string', 'min:3', 'max:32'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'regex:/[A-Za-z]/', 'regex:/[0-9]/'],
            'birth_date' => ['required', 'date'],
            'accepted_terms' => ['required', 'accepted'],
        ]);

        $email = strtolower(trim($validated['email']));
        $username = preg_replace('/[^a-z0-9_]/', '', strtolower(ltrim(trim($validated['username']), '@'))) ?? '';

        if (strlen($username) < 3) {
            return response()->json([
                'code' => 'validation_error',
                'message' => 'Username must contain at least 3 alphanumeric or underscore characters.',
            ], 422);
        }

        if (Carbon::parse($validated['birth_date'])->age < 13) {
            return response()->json([
                'code' => 'underage_guardian',
                'message' => 'You must be at least 13 years old to create an account.',
            ], 422);
        }

        if (User::where('email', $email)->exists()) {
            return response()->json([
                'code' => 'email_taken',
                'message' => 'An account with this email address already exists.',
            ], 409);
        }

        if (User::where('username', $username)->exists()) {
            return response()->json([
                'code' => 'username_taken',
                'message' => 'That username handle is already taken.',
            ], 409);
        }

        $user = User::create([
            'email' => $email,
            'username' => $username,
            'display_name' => trim($validated['display_name']),
            'password' => $validated['password'],
            'birth_date' => Carbon::parse($validated['birth_date'])->toDateString(),
            'locale' => $request->header('Accept-Language', 'en-US'),
        ]);

        $token = $user->createToken('android-app')->plainTextToken;

        return response()->json([
            'access_token' => $token,
            'refresh_token' => '',
            'user' => $this->serializeUser($user),
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'remember_me' => ['sometimes', 'boolean'],
        ]);

        $user = User::where('email', strtolower(trim($validated['email'])))->first();

        if ($user === null || !Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'code' => 'invalid_credentials',
                'message' => 'Email or password does not match our records.',
            ], 401);
        }

        $token = $user->createToken('android-app')->plainTextToken;

        return response()->json([
            'access_token' => $token,
            'refresh_token' => '',
            'user' => $this->serializeUser($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json(['status' => 'logged_out']);
    }

    public function refresh(Request $request): JsonResponse
    {
        $user = $request->user();
        $request->user()->currentAccessToken()?->delete();
        $token = $user->createToken('android-app')->plainTextToken;

        return response()->json([
            'access_token' => $token,
            'refresh_token' => '',
            'user' => $this->serializeUser($user),
        ]);
    }

    public function passwordReset(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ]);

        Password::sendResetLink(['email' => strtolower(trim($validated['email']))]);

        return response()->json([
            'status' => 'reset_link_dispatched',
        ]);
    }

    public function resendVerification(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        return response()->json(['status' => 'verification_sent']);
    }

    public function verifyEmail(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        return response()->json([
            'access_token' => $request->bearerToken() ?? '',
            'refresh_token' => '',
            'user' => $this->serializeUser($user),
        ]);
    }

    public function changePendingEmail(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        $newEmail = strtolower(trim($validated['email']));
        $user = $request->user();

        if ($newEmail !== $user->email && User::where('email', $newEmail)->exists()) {
            return response()->json([
                'code' => 'email_taken',
                'message' => 'That email address is already registered.',
            ], 409);
        }

        $user->forceFill([
            'email' => $newEmail,
            'email_verified_at' => null,
        ])->save();

        return response()->json([
            'access_token' => $request->bearerToken() ?? '',
            'refresh_token' => '',
            'user' => $this->serializeUser($user),
        ]);
    }

    private function serializeUser(User $user): array
    {
        return [
            'id' => $user->id,
            'email' => $user->email,
            'username' => $user->username,
            'display_name' => $user->display_name,
            'email_verified' => $user->email_verified_at !== null,
            'role' => $user->role,
        ];
    }
}
