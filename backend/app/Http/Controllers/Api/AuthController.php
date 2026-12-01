<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            return response()->json([
                'message' => 'Invalid email or password.',
            ], 401);
        }

        if ($user->two_factor_enabled) {
            $code = (string) random_int(100000, 999999);
            $user->forceFill([
                'two_factor_code' => $code,
                'two_factor_expires_at' => now()->addMinutes(10),
            ])->save();

            return response()->json([
                'requires_2fa' => true,
                'email' => $user->email,
                'message' => '2FA verification code required.',
            ]);
        }

        $token = $user->createToken('admin-panel')->plainTextToken;

        AuditLogService::record('admin.login', $user, null, ['email' => $user->email], $user->id);

        return response()->json([
            'requires_2fa' => false,
            'token' => $token,
            'user' => $this->serializeUser($user),
        ]);
    }

    public function verify2fa(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'code' => ['required', 'string'],
        ]);

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! $user->two_factor_enabled) {
            return response()->json(['message' => 'Invalid 2FA verification request.'], 422);
        }

        $testBypass = ! app()->isProduction() ? config('callforce.test_2fa_code') : null;
        $matchesStored = $user->two_factor_code !== null
            && hash_equals($user->two_factor_code, $data['code'])
            && $user->two_factor_expires_at?->isFuture();
        $matchesBypass = $testBypass && hash_equals((string) $testBypass, $data['code']);

        if (! $matchesStored && ! $matchesBypass) {
            return response()->json(['message' => 'Invalid or expired 2FA code.'], 401);
        }

        $user->forceFill([
            'two_factor_code' => null,
            'two_factor_expires_at' => null,
        ])->save();

        $token = $user->createToken('admin-panel')->plainTextToken;

        AuditLogService::record('admin.login_2fa', $user, null, ['email' => $user->email], $user->id);

        return response()->json([
            'token' => $token,
            'user' => $this->serializeUser($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $this->serializeUser($request->user()),
        ]);
    }

    public function toggle2fa(Request $request): JsonResponse
    {
        $user = $request->user();
        $old = ['two_factor_enabled' => $user->two_factor_enabled];
        $user->two_factor_enabled = ! $user->two_factor_enabled;
        $user->save();

        AuditLogService::record('admin.toggle_2fa', $user, $old, ['two_factor_enabled' => $user->two_factor_enabled]);

        return response()->json([
            'user' => $this->serializeUser($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    private function serializeUser(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'two_factor_enabled' => $user->two_factor_enabled,
        ];
    }
}
