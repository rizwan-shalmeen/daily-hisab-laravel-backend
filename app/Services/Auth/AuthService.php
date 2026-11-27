<?php

namespace App\Services\Auth;

use App\Models\Device;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthService
{
    public function register(array $data): array
    {
        $normalizedPhone = \App\Services\User\UserSyncService::normalizePhoneNumber($data['phone_number']);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone_number' => $normalizedPhone,
            'password' => Hash::make($data['password']),
            'role' => 'user',
            'is_active' => true,
        ]);

        event(new Registered($user));

        if (!empty($data['device_id'])) {
            Device::updateOrCreate(
                ['user_id' => $user->id, 'device_id' => $data['device_id']],
                [
                    'device_name' => $data['device_name'] ?? 'Android Device',
                    'platform' => $data['platform'] ?? 'android',
                    'last_active_at' => now(),
                ]
            );
        }

        $token = $user->createToken('auth-token')->plainTextToken;

        return [
            'user' => $user,
            'token' => $token,
        ];
    }

    public function login(array $credentials): array
    {
        $user = User::where('email', $credentials['email'])->first();

        if (!$user || !Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        if (!$user->is_active) {
            throw ValidationException::withMessages([
                'email' => ['Your account has been deactivated. Please contact support.'],
            ]);
        }

        if (!empty($credentials['device_id'])) {
            Device::updateOrCreate(
                ['user_id' => $user->id, 'device_id' => $credentials['device_id']],
                [
                    'device_name' => $credentials['device_name'] ?? 'Android Device',
                    'platform' => $credentials['platform'] ?? 'android',
                    'last_active_at' => now(),
                ]
            );
        }

        $token = $user->createToken('auth-token')->plainTextToken;

        return [
            'user' => $user,
            'token' => $token,
        ];
    }

    public function logout(User $user): void
    {
        $user->currentAccessToken()->delete();
    }
}
