<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\TenantResource;
use App\Http\Resources\UserResource;
use App\Models\Tenant;
use App\Models\User;
use App\Services\DemoWorkspace;
use App\Services\GuestWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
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

    /**
     * Sign up: creates the user and a new organisation they are admin of,
     * with the standard departments, then signs them in.
     */
    public function register(RegisterRequest $request, DemoWorkspace $demo): JsonResponse
    {
        $data = $request->validated();

        $user = DB::transaction(function () use ($data, $demo) {
            $tenant = Tenant::create([
                'code' => $this->uniqueTenantCode($data['organisation']),
                'name' => $data['organisation'],
                'next_employee_number' => 1001,
            ]);

            $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);
            $user->tenants()->attach($tenant, ['role' => 'admin', 'is_default' => true]);

            // Departments only: there is no department editor yet, and employees need one.
            $demo->seed($tenant, '', []);

            return $user;
        });

        $token = $user->createToken($data['device_name'] ?? 'mobile')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => new UserResource($user),
            'tenants' => TenantResource::collection($user->tenants()->orderBy('name')->get()),
        ], 201);
    }

    /** "acme-corp", or "acme-corp-x7k2q" when taken. Never starts with the guest prefix. */
    private function uniqueTenantCode(string $organisation): string
    {
        $base = Str::limit(Str::slug($organisation), 30, '') ?: 'org';
        if (str_starts_with($base, GuestWorkspace::TENANT_PREFIX)) {
            $base = 'org-'.$base;
        }

        $code = $base;
        while (Tenant::query()->where('code', $code)->exists()) {
            $code = $base.'-'.Str::lower(Str::random(5));
        }

        return $code;
    }

    /** "Sign in as guest": a fresh sandbox tenant with sample data, deleted on logout. */
    public function guest(Request $request, GuestWorkspace $guests): JsonResponse
    {
        $data = $request->validate(['device_name' => ['nullable', 'string', 'max:100']]);

        $user = $guests->create();
        $token = $user->createToken($data['device_name'] ?? 'mobile-guest')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => new UserResource($user),
            'tenants' => TenantResource::collection($user->tenants()->orderBy('name')->get()),
        ], 201);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'user' => new UserResource($user),
            'tenants' => TenantResource::collection($user->tenants()->orderBy('name')->get()),
        ]);
    }

    public function logout(Request $request, GuestWorkspace $guests): Response
    {
        $user = $request->user();

        if ($user->is_guest) {
            $guests->destroy($user);

            return response()->noContent();
        }

        $user->currentAccessToken()?->delete();

        return response()->noContent();
    }
}
