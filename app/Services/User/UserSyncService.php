<?php

namespace App\Services\User;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserSyncService
{
    /**
     * Standardize Pakistani phone number into standard 11-digit local format: 03XXXXXXXXX.
     */
    public static function normalizePhoneNumber(?string $phone): ?string
    {
        if (empty($phone)) {
            return null;
        }

        // Strip non-digits
        $cleaned = preg_replace('/[^0-9]/', '', $phone);

        // Format +923XXXXXXXXX -> 03XXXXXXXXX
        if (str_starts_with($cleaned, '92') && strlen($cleaned) === 12) {
            return '0' . substr($cleaned, 2);
        }

        // Format 00923XXXXXXXXX -> 03XXXXXXXXX
        if (str_starts_with($cleaned, '0092') && strlen($cleaned) === 14) {
            return '0' . substr($cleaned, 4);
        }

        // Format 3XXXXXXXXX (10 digits without leading 0) -> 03XXXXXXXXX
        if (str_starts_with($cleaned, '3') && strlen($cleaned) === 10) {
            return '0' . $cleaned;
        }

        return $cleaned ?: null;
    }

    /**
     * Ensure a user exists for the given phone number across all modules.
     * If not in users table, automatically registers an active account with a generated placeholder email.
     * Returns the existing or newly created User model.
     */
    public static function findOrCreateByPhone(string $rawPhone, ?string $fallbackName = null): ?User
    {
        $normalized = self::normalizePhoneNumber($rawPhone);
        if (!$normalized) {
            return null;
        }

        // Search for user by normalized phone
        $user = User::where('phone_number', $normalized)
            ->orWhere('phone_number', '+92' . substr($normalized, 1))
            ->first();

        if ($user) {
            // Update name if currently placeholder or provided better name
            if ($fallbackName && (empty($user->name) || str_starts_with($user->name, 'User '))) {
                $user->update(['name' => trim($fallbackName)]);
            }
            return $user;
        }

        // Create new User account for this phone
        $name = !empty($fallbackName) ? trim($fallbackName) : 'User ' . substr($normalized, -4);
        $uniqueSuffix = substr(md5($normalized), 0, 8);
        $placeholderEmail = "member_{$normalized}_{$uniqueSuffix}@dailyhisab.pk";

        return User::create([
            'name' => $name,
            'phone_number' => $normalized,
            'email' => $placeholderEmail,
            'password' => Hash::make(Str::random(16)),
            'role' => 'user',
            'is_active' => true,
        ]);
    }
}
