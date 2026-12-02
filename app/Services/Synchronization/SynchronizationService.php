<?php

namespace App\Services\Synchronization;

use App\Models\Customer;
use App\Models\CustomerTransaction;
use App\Models\Device;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseItem;
use App\Models\Income;
use App\Models\IncomeCategory;
use App\Models\SyncLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SynchronizationService
{
    public function push(User $user, array $data, string $clientIp): array
    {
        return DB::transaction(function () use ($user, $data, $clientIp) {
            $deviceId = $data['device_id'];
            $device = Device::firstOrCreate(
                ['user_id' => $user->id, 'device_id' => $deviceId],
                ['device_name' => 'Android Client', 'platform' => 'android', 'last_active_at' => now()]
            );
            $device->update(['last_active_at' => now()]);

            $pushedCount = 0;
            $conflicts = 0;
            $syncedIds = [
                'customers' => [],
                'customer_transactions' => [],
                'incomes' => [],
                'expenses' => [],
            ];

            // 1. Process Customers
            if (!empty($data['customers'])) {
                foreach ($data['customers'] as $c) {
                    $existing = Customer::withTrashed()->find($c['id']);

                    if ($existing && $existing->user_id !== $user->id) {
                        continue; // Isolate user records
                    }

                    if (!$existing) {
                        Customer::create([
                            'id' => $c['id'],
                            'user_id' => $user->id,
                            'name' => $c['name'],
                            'phone_number' => $c['phone_number'] ?? null,
                            'address' => $c['address'] ?? null,
                            'is_archived' => $c['is_archived'] ?? false,
                            'current_balance' => 0.00,
                            'version' => $c['version'] ?? 1,
                            'created_at' => Carbon::parse($c['created_at']),
                            'updated_at' => Carbon::parse($c['updated_at']),
                            'deleted_at' => !empty($c['deleted_at']) ? Carbon::parse($c['deleted_at']) : null,
                        ]);
                    } else {
                        // Conflict detection: if client version >= server version, update
                        if (($c['version'] ?? 1) >= $existing->version) {
                            $existing->update([
                                'name' => $c['name'],
                                'phone_number' => $c['phone_number'] ?? null,
                                'address' => $c['address'] ?? null,
                                'is_archived' => $c['is_archived'] ?? false,
                                'version' => ($c['version'] ?? 1) + 1,
                                'updated_at' => Carbon::parse($c['updated_at']),
                                'deleted_at' => !empty($c['deleted_at']) ? Carbon::parse($c['deleted_at']) : null,
                            ]);
                        } else {
                            $conflicts++;
                        }
                    }
                    $syncedIds['customers'][] = $c['id'];
                    $pushedCount++;
                }
            }

            // 2. Process Customer Transactions
            if (!empty($data['customer_transactions'])) {
                foreach ($data['customer_transactions'] as $tx) {
                    $existing = CustomerTransaction::withTrashed()->find($tx['id']);

                    if ($existing && $existing->user_id !== $user->id) {
                        continue;
                    }

                    // Ensure customer belongs to this user
                    $customer = Customer::withTrashed()->where('id', $tx['customer_id'])->where('user_id', $user->id)->first();
                    if (!$customer) {
                        continue;
                    }

                    if (!$existing) {
                        CustomerTransaction::create([
                            'id' => $tx['id'],
                            'user_id' => $user->id,
                            'customer_id' => $tx['customer_id'],
                            'type' => $tx['type'],
                            'amount' => $tx['amount'],
                            'transaction_date' => $tx['transaction_date'],
                            'description' => $tx['description'] ?? null,
                            'idempotency_key' => $tx['idempotency_key'] ?? null,
                            'version' => $tx['version'] ?? 1,
                            'created_at' => Carbon::parse($tx['created_at']),
                            'updated_at' => Carbon::parse($tx['updated_at']),
                            'deleted_at' => !empty($tx['deleted_at']) ? Carbon::parse($tx['deleted_at']) : null,
                        ]);
                    } else {
                        if (($tx['version'] ?? 1) >= $existing->version) {
                            $existing->update([
                                'type' => $tx['type'],
                                'amount' => $tx['amount'],
                                'transaction_date' => $tx['transaction_date'],
                                'description' => $tx['description'] ?? null,
                                'version' => ($tx['version'] ?? 1) + 1,
                                'updated_at' => Carbon::parse($tx['updated_at']),
                                'deleted_at' => !empty($tx['deleted_at']) ? Carbon::parse($tx['deleted_at']) : null,
                            ]);
                        } else {
                            $conflicts++;
                        }
                    }

                    $customer->recalculateBalance();
                    $syncedIds['customer_transactions'][] = $tx['id'];
                    $pushedCount++;
                }
            }

            // 3. Process Incomes
            if (!empty($data['incomes'])) {
                foreach ($data['incomes'] as $inc) {
                    $existing = Income::withTrashed()->find($inc['id']);
                    if ($existing && $existing->user_id !== $user->id) {
                        continue;
                    }

                    if (!$existing) {
                        Income::create([
                            'id' => $inc['id'],
                            'user_id' => $user->id,
                            'category_id' => $inc['category_id'] ?? null,
                            'amount' => $inc['amount'],
                            'transaction_date' => $inc['transaction_date'],
                            'description' => $inc['description'] ?? null,
                            'idempotency_key' => $inc['idempotency_key'] ?? null,
                            'version' => $inc['version'] ?? 1,
                            'created_at' => Carbon::parse($inc['created_at']),
                            'updated_at' => Carbon::parse($inc['updated_at']),
                            'deleted_at' => !empty($inc['deleted_at']) ? Carbon::parse($inc['deleted_at']) : null,
                        ]);
                    } else {
                        if (($inc['version'] ?? 1) >= $existing->version) {
                            $existing->update([
                                'category_id' => $inc['category_id'] ?? null,
                                'amount' => $inc['amount'],
                                'transaction_date' => $inc['transaction_date'],
                                'description' => $inc['description'] ?? null,
                                'version' => ($inc['version'] ?? 1) + 1,
                                'updated_at' => Carbon::parse($inc['updated_at']),
                                'deleted_at' => !empty($inc['deleted_at']) ? Carbon::parse($inc['deleted_at']) : null,
                            ]);
                        } else {
                            $conflicts++;
                        }
                    }
                    $syncedIds['incomes'][] = $inc['id'];
                    $pushedCount++;
                }
            }

            // 4. Process Expenses
            if (!empty($data['expenses'])) {
                foreach ($data['expenses'] as $exp) {
                    $existing = Expense::withTrashed()->find($exp['id']);
                    if ($existing && $existing->user_id !== $user->id) {
                        continue;
                    }

                    $itemsData = $exp['items'] ?? [];
                    $expAmount = $exp['amount'];
                    if (!empty($itemsData)) {
                        $totalCents = 0;
                        foreach ($itemsData as $it) {
                            $totalCents += (int) round(((float) $it['price']) * 100);
                        }
                        $expAmount = number_format($totalCents / 100, 2, '.', '');
                    }

                    if (!$existing) {
                        $expenseModel = Expense::create([
                            'id' => $exp['id'],
                            'user_id' => $user->id,
                            'category_id' => $exp['category_id'] ?? null,
                            'amount' => $expAmount,
                            'transaction_date' => $exp['transaction_date'],
                            'description' => $exp['description'] ?? null,
                            'idempotency_key' => $exp['idempotency_key'] ?? null,
                            'version' => $exp['version'] ?? 1,
                            'created_at' => Carbon::parse($exp['created_at']),
                            'updated_at' => Carbon::parse($exp['updated_at']),
                            'deleted_at' => !empty($exp['deleted_at']) ? Carbon::parse($exp['deleted_at']) : null,
                        ]);

                        foreach ($itemsData as $it) {
                            $cents = (int) round(((float) $it['price']) * 100);
                            ExpenseItem::create([
                                'id' => $it['id'] ?? (string) Str::uuid(),
                                'expense_id' => $expenseModel->id,
                                'purpose' => trim($it['purpose']),
                                'price' => number_format($cents / 100, 2, '.', ''),
                            ]);
                        }
                    } else {
                        if (($exp['version'] ?? 1) >= $existing->version) {
                            $existing->update([
                                'category_id' => $exp['category_id'] ?? null,
                                'amount' => $expAmount,
                                'transaction_date' => $exp['transaction_date'],
                                'description' => $exp['description'] ?? null,
                                'version' => ($exp['version'] ?? 1) + 1,
                                'updated_at' => Carbon::parse($exp['updated_at']),
                                'deleted_at' => !empty($exp['deleted_at']) ? Carbon::parse($exp['deleted_at']) : null,
                            ]);

                            if (!empty($itemsData)) {
                                ExpenseItem::where('expense_id', $existing->id)->forceDelete();
                                foreach ($itemsData as $it) {
                                    $cents = (int) round(((float) $it['price']) * 100);
                                    ExpenseItem::create([
                                        'id' => $it['id'] ?? (string) Str::uuid(),
                                        'expense_id' => $existing->id,
                                        'purpose' => trim($it['purpose']),
                                        'price' => number_format($cents / 100, 2, '.', ''),
                                    ]);
                                }
                            }
                        } else {
                            $conflicts++;
                        }
                    }
                    $syncedIds['expenses'][] = $exp['id'];
                    $pushedCount++;
                }
            }

            SyncLog::create([
                'id' => (string) Str::uuid(),
                'user_id' => $user->id,
                'device_id' => $device->id,
                'sync_type' => 'push',
                'status' => 'success',
                'records_pushed' => $pushedCount,
                'records_pulled' => 0,
                'conflicts_resolved' => $conflicts,
                'details' => ['synced_ids' => $syncedIds],
                'client_ip' => $clientIp,
            ]);

            return [
                'server_time' => now()->toIso8601String(),
                'records_synced' => $pushedCount,
                'conflicts' => $conflicts,
                'synced_ids' => $syncedIds,
            ];
        });
    }

    public function pull(User $user, ?string $since = null): array
    {
        $sinceDate = $since ? Carbon::parse($since) : null;

        $customers = Customer::withTrashed()
            ->where('user_id', $user->id)
            ->when($sinceDate, fn($q) => $q->where('updated_at', '>=', $sinceDate))
            ->get();

        $transactions = CustomerTransaction::withTrashed()
            ->where('user_id', $user->id)
            ->when($sinceDate, fn($q) => $q->where('updated_at', '>=', $sinceDate))
            ->get();

        $incomes = Income::withTrashed()
            ->where('user_id', $user->id)
            ->when($sinceDate, fn($q) => $q->where('updated_at', '>=', $sinceDate))
            ->get();

        $expenses = Expense::withTrashed()
            ->with('items')
            ->where('user_id', $user->id)
            ->when($sinceDate, fn($q) => $q->where('updated_at', '>=', $sinceDate))
            ->get();

        $expenseCategories = ExpenseCategory::withTrashed()
            ->where(fn($q) => $q->where('user_id', $user->id)->orWhere('is_default', true))
            ->when($sinceDate, fn($q) => $q->where('updated_at', '>=', $sinceDate))
            ->get();

        $incomeCategories = IncomeCategory::withTrashed()
            ->where(fn($q) => $q->where('user_id', $user->id)->orWhere('is_default', true))
            ->when($sinceDate, fn($q) => $q->where('updated_at', '>=', $sinceDate))
            ->get();

        return [
            'server_time' => now()->toIso8601String(),
            'customers' => $customers,
            'customer_transactions' => $transactions,
            'incomes' => $incomes,
            'expenses' => $expenses,
            'expense_categories' => $expenseCategories,
            'income_categories' => $incomeCategories,
        ];
    }
}
