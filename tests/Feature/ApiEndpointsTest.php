<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\ExpenseCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiEndpointsTest extends TestCase
{
    public function test_user_registration_and_login()
    {
        $uniqueEmail = 'test_' . uniqid() . '@example.com';

        // 1. Register
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Ahmed Khan',
            'email' => $uniqueEmail,
            'phone_number' => '+923001122334',
            'password' => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
            'device_id' => 'device-test-01',
        ]);

        $response->assertStatus(201)
                 ->assertJsonPath('success', true);

        $token = $response->json('data.token');
        $this->assertNotEmpty($token);

        // 2. Me
        $meRes = $this->withHeader('Authorization', 'Bearer ' . $token)
                      ->getJson('/api/v1/auth/me');
        $meRes->assertStatus(200)
              ->assertJsonPath('data.email', $uniqueEmail);

        // 3. Create Customer
        $custRes = $this->withHeader('Authorization', 'Bearer ' . $token)
                        ->postJson('/api/v1/customers', [
                            'name' => 'Babar Azam Store',
                            'phone_number' => '+923219988776',
                            'address' => 'Liberty Market, Lahore',
                        ]);
        $custRes->assertStatus(201)
                ->assertJsonPath('success', true);

        $customerId = $custRes->json('data.id');

        // 4. Record Udhaar (Credit Given)
        $txRes1 = $this->withHeader('Authorization', 'Bearer ' . $token)
                       ->postJson("/api/v1/customers/{$customerId}/transactions", [
                           'type' => 'credit_given',
                           'amount' => 5000.00,
                           'transaction_date' => now()->toDateString(),
                           'description' => 'Grocery items purchase',
                       ]);
        $txRes1->assertStatus(201);

        // 5. Record Payment Received
        $txRes2 = $this->withHeader('Authorization', 'Bearer ' . $token)
                       ->postJson("/api/v1/customers/{$customerId}/transactions", [
                           'type' => 'payment_received',
                           'amount' => 2000.00,
                           'transaction_date' => now()->toDateString(),
                           'description' => 'Partial cash payment',
                       ]);
        $txRes2->assertStatus(201);

        // 6. Check Customer Balance
        $custCheck = $this->withHeader('Authorization', 'Bearer ' . $token)
                          ->getJson("/api/v1/customers/{$customerId}");
        $custCheck->assertStatus(200)
                  ->assertJsonPath('data.current_balance', '3000.00');

        // 7. Add Expense
        $expRes = $this->withHeader('Authorization', 'Bearer ' . $token)
                       ->postJson('/api/v1/expenses', [
                           'amount' => 1500.00,
                           'transaction_date' => now()->toDateString(),
                           'description' => 'Electricity bill portion',
                       ]);
        $expRes->assertStatus(201);

        // 8. Add Income
        $incRes = $this->withHeader('Authorization', 'Bearer ' . $token)
                       ->postJson('/api/v1/incomes', [
                           'amount' => 25000.00,
                           'transaction_date' => now()->toDateString(),
                           'description' => 'Consulting fee',
                       ]);
        $incRes->assertStatus(201);

        // 9. Dashboard report
        $reportRes = $this->withHeader('Authorization', 'Bearer ' . $token)
                          ->getJson('/api/v1/reports/dashboard');
        $reportRes->assertStatus(200)
                  ->assertJsonPath('data.khata.outstanding', '3000.00');
    }

    public function test_offline_sync_push_and_pull()
    {
        $user = User::where('email', 'demo@dailyhisab.pk')->first();
        $token = $user->createToken('sync-test')->plainTextToken;

        $newCustId = (string) \Illuminate\Support\Str::uuid();
        $newTxId = (string) \Illuminate\Support\Str::uuid();
        $newExpId = (string) \Illuminate\Support\Str::uuid();

        $pushPayload = [
            'device_id' => 'android-test-device-uuid',
            'customers' => [
                [
                    'id' => $newCustId,
                    'name' => 'Offline Created Kiryana Store',
                    'phone_number' => '+923334445556',
                    'address' => 'Saddar, Rawalpindi',
                    'is_archived' => false,
                    'version' => 1,
                    'created_at' => now()->toIso8601String(),
                    'updated_at' => now()->toIso8601String(),
                ]
            ],
            'customer_transactions' => [
                [
                    'id' => $newTxId,
                    'customer_id' => $newCustId,
                    'type' => 'credit_given',
                    'amount' => 8500.50,
                    'transaction_date' => now()->toDateString(),
                    'description' => 'Flour and oil cartons',
                    'idempotency_key' => 'idemp-' . $newTxId,
                    'version' => 1,
                    'created_at' => now()->toIso8601String(),
                    'updated_at' => now()->toIso8601String(),
                ]
            ],
            'expenses' => [
                [
                    'id' => $newExpId,
                    'amount' => 450.00,
                    'transaction_date' => now()->toDateString(),
                    'description' => 'Delivery rider fuel',
                    'idempotency_key' => 'idemp-' . $newExpId,
                    'version' => 1,
                    'created_at' => now()->toIso8601String(),
                    'updated_at' => now()->toIso8601String(),
                ]
            ],
            'incomes' => [],
        ];

        // Push sync
        $pushRes = $this->withHeader('Authorization', 'Bearer ' . $token)
                        ->postJson('/api/v1/sync/push', $pushPayload);
        $pushRes->assertStatus(200)
                ->assertJsonPath('success', true)
                ->assertJsonPath('data.records_synced', 3);

        // Verify database persistence in PostgreSQL
        $this->assertDatabaseHas('customers', ['id' => $newCustId, 'name' => 'Offline Created Kiryana Store']);
        $this->assertDatabaseHas('customer_transactions', ['id' => $newTxId, 'amount' => 8500.50]);

        // Pull sync
        $pullRes = $this->withHeader('Authorization', 'Bearer ' . $token)
                        ->getJson('/api/v1/sync/pull');
        $pullRes->assertStatus(200)
                ->assertJsonPath('success', true);
        $this->assertNotEmpty($pullRes->json('data.customers'));
    }

    public function test_admin_authorization_and_stats()
    {
        $admin = User::where('email', 'admin@dailyhisab.pk')->first();

        $statsRes = $this->actingAs($admin, 'sanctum')
                         ->getJson('/api/v1/admin/stats');

        $statsRes->assertStatus(200)
                 ->assertJsonPath('success', true);
        $this->assertGreaterThanOrEqual(1, $statsRes->json('data.total_users'));

        // Normal user should be rejected (403)
        $user = User::where('email', 'demo@dailyhisab.pk')->first();

        $forbiddenRes = $this->actingAs($user, 'sanctum')
                             ->getJson('/api/v1/admin/stats');
        $forbiddenRes->assertStatus(403);
    }
}
