<?php

namespace App\Services\Khata;

use App\Models\Customer;
use App\Models\CustomerTransaction;
use App\Models\User;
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
