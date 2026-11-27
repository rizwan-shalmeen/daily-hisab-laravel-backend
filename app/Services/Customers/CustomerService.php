<?php

namespace App\Services\Customers;

use App\Models\Customer;
use App\Models\User;
use App\Services\User\UserSyncService;
use App\Jobs\SendUserNotificationJob;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CustomerService
{
    public function getCustomers(User $user, ?string $search = null, bool $includeArchived = false): LengthAwarePaginator
    {
        $query = $user->customers()->latest();

        if (!$includeArchived) {
            $query->where('is_archived', false);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'ilike', "%{$search}%")
                  ->orWhere('phone_number', 'like', "%{$search}%");
            });
        }

        return $query->paginate(25);
    }

    public function createCustomer(User $user, array $data): Customer
    {
        return DB::transaction(function () use ($user, $data) {
            $normalizedPhone = null;
            $linkedUser = null;

            if (!empty($data['phone_number'])) {
                // Ensure customer phone number is registered in users table for push & email notifications
                $linkedUser = UserSyncService::findOrCreateByPhone($data['phone_number'], $data['name']);
                $normalizedPhone = $linkedUser?->phone_number ?: UserSyncService::normalizePhoneNumber($data['phone_number']);
            }

            $customer = $user->customers()->create([
                'id' => $data['id'] ?? (string) Str::uuid(),
                'name' => $data['name'],
                'phone_number' => $normalizedPhone ?: ($data['phone_number'] ?? null),
                'address' => $data['address'] ?? null,
                'is_archived' => $data['is_archived'] ?? false,
                'current_balance' => 0.00,
                'version' => 1,
            ]);

            // Dispatch notification if customer is registered and distinct from user
            if ($linkedUser && $linkedUser->id !== $user->id) {
                SendUserNotificationJob::dispatch(
                    $linkedUser->id,
                    "Added to {$user->name}'s Khata",
                    "Assalam-o-Alaikum {$customer->name}! You have been registered in {$user->name}'s Udhaar/Khata register on Daily Hisab.",
                    [
                        'Shopkeeper / User' => $user->name,
                        'Customer Name' => $customer->name,
                        'Opening Balance' => 'Rs. 0.00',
                    ],
                    [
                        'type' => 'customer_registered',
                        'customer_id' => $customer->id,
                    ]
                );
            }

            return $customer;
        });
    }

    public function updateCustomer(Customer $customer, array $data): Customer
    {
        return DB::transaction(function () use ($customer, $data) {
            $customer->update([
                'name' => $data['name'] ?? $customer->name,
                'phone_number' => $data['phone_number'] ?? $customer->phone_number,
                'address' => $data['address'] ?? $customer->address,
                'is_archived' => $data['is_archived'] ?? $customer->is_archived,
                'version' => $customer->version + 1,
            ]);
            return $customer;
        });
    }

    public function deleteCustomer(Customer $customer): bool
    {
        return DB::transaction(function () use ($customer) {
            // Delete customer and their transactions safely
            $customer->transactions()->delete();
            return $customer->delete();
        });
    }
}
