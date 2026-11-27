<?php

namespace App\Services\Khata;

use App\Models\Customer;
use App\Models\CustomerTransaction;
use App\Models\User;
use App\Services\User\UserSyncService;
use App\Jobs\SendUserNotificationJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class KhataService
{
    public function getCustomerTransactions(Customer $customer)
    {
        return $customer->transactions()->orderBy('transaction_date', 'desc')->orderBy('created_at', 'desc')->get();
    }

    public function recordTransaction(User $user, Customer $customer, array $data): CustomerTransaction
    {
        return DB::transaction(function () use ($user, $customer, $data) {
            // Check idempotency if provided
            if (!empty($data['idempotency_key'])) {
                $existing = CustomerTransaction::where('idempotency_key', $data['idempotency_key'])->first();
                if ($existing) {
                    return $existing;
                }
            }

            $tx = CustomerTransaction::create([
                'id' => $data['id'] ?? (string) Str::uuid(),
                'user_id' => $user->id,
                'customer_id' => $customer->id,
                'type' => $data['type'],
                'amount' => $data['amount'],
                'transaction_date' => $data['transaction_date'],
                'description' => $data['description'] ?? null,
                'idempotency_key' => $data['idempotency_key'] ?? null,
                'version' => 1,
            ]);

            $customer->recalculateBalance();

            // Dispatch notification (Push + Email) to the customer if phone matches an existing or newly created user
            if (!empty($customer->phone_number)) {
                $linkedUser = UserSyncService::findOrCreateByPhone($customer->phone_number, $customer->name);
                if ($linkedUser && $linkedUser->id !== $user->id) {
                    $isCredit = $data['type'] === 'credit_given';
                    $txTitle = $isCredit ? "Udhaar Given: Rs. " . number_format($data['amount']) : "Payment Received: Rs. " . number_format($data['amount']);
                    $txBody = $isCredit
                        ? "A new credit of Rs. " . number_format($data['amount']) . " was added by {$user->name}. Current balance: Rs. " . number_format($customer->fresh()->current_balance)
                        : "A payment of Rs. " . number_format($data['amount']) . " was recorded by {$user->name}. Remaining balance: Rs. " . number_format($customer->fresh()->current_balance);

                    SendUserNotificationJob::dispatch(
                        $linkedUser->id,
                        $txTitle,
                        $txBody,
                        [
                            'From' => $user->name,
                            'Transaction Type' => $isCredit ? 'Credit Given (Udhaar)' : 'Payment Received (Wasooli)',
                            'Amount' => 'Rs. ' . number_format($data['amount']),
                            'Date' => $data['transaction_date'],
                            'New Current Balance' => 'Rs. ' . number_format($customer->fresh()->current_balance),
                            'Note' => $data['description'] ?? 'N/A',
                        ],
                        [
                            'type' => 'customer_transaction',
                            'customer_id' => $customer->id,
                        ]
                    );
                }
            }

            return $tx;
        });
    }

    public function updateTransaction(CustomerTransaction $transaction, array $data): CustomerTransaction
    {
        return DB::transaction(function () use ($transaction, $data) {
            $transaction->update([
                'type' => $data['type'] ?? $transaction->type,
                'amount' => $data['amount'] ?? $transaction->amount,
                'transaction_date' => $data['transaction_date'] ?? $transaction->transaction_date,
                'description' => $data['description'] ?? $transaction->description,
                'version' => $transaction->version + 1,
            ]);

            $transaction->customer->recalculateBalance();

            return $transaction;
        });
    }

    public function deleteTransaction(CustomerTransaction $transaction): bool
    {
        return DB::transaction(function () use ($transaction) {
            $customer = $transaction->customer;
            $res = $transaction->delete();
            $customer->recalculateBalance();
            return $res;
        });
    }
}
