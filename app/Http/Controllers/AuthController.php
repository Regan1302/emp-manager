<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Resources\TenantResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    public function login(LoginRequest $request): JsonResponse
    {
        $email = Str::lower(trim($request->validated('email')));
        $key = 'login:'.$email.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($key);

            return response()->json([
                'message' => "Too many sign-in attempts. Try again in {$seconds} seconds.",
            ], 429, ['Retry-After' => $seconds]);
        }

        $user = User::query()->where('email', $email)->first();

        if (! $user || ! Hash::check($request->validated('password'), $user->password)) {
            RateLimiter::hit($key, 60);

            return response()->json([
                'message' => 'Incorrect email or password. Please try again.',
                'errors' => ['email' => ['Incorrect email or password. Please try again.']],
            ], 422);
        }

        RateLimiter::clear($key);

        $tenants = $user->tenants()->orderBy('name')->get();
        if ($tenants->isEmpty()) {
            return response()->json(['message' => 'Your account isn’t linked to any organisation yet.'], 403);
        }

        $token = $user->createToken($request->validated('device_name') ?: 'mobile')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => new UserResource($user),
            'tenants' => TenantResource::collection($tenants),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'user' => new UserResource($user),
            'tenants' => TenantResource::collection($user->tenants()->orderBy('name')->get()),
        ]);
    }

    public function logout(Request $request): Response
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->noContent();
    }
}
