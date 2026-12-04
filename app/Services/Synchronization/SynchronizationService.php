<?php

namespace App\Services\Synchronization;

use App\Models\Customer;
use App\Models\CustomerTransaction;
use App\Models\Device;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseGroup;
use App\Models\ExpenseGroupMember;
use App\Models\ExpenseItem;
use App\Models\GroupExpense;
use App\Models\GroupExpenseItem;
use App\Models\GroupExpenseSplit;
use App\Models\Income;
use App\Models\IncomeCategory;
use App\Models\SyncLog;
use App\Models\User;
use App\Services\GroupExpenseService;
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
                'expense_groups' => [],
                'group_expenses' => [],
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

            // 5. Process Expense Groups & Members
            if (!empty($data['expense_groups'])) {
                foreach ($data['expense_groups'] as $grp) {
                    $existingGroup = ExpenseGroup::withTrashed()->find($grp['id']);

                    if (!$existingGroup) {
                        $existingGroup = ExpenseGroup::create([
                            'id' => $grp['id'],
                            'created_by' => $user->id,
                            'name' => trim($grp['name']),
                            'description' => $grp['description'] ?? null,
                            'status' => $grp['status'] ?? 'active',
                            'version' => $grp['version'] ?? 1,
                            'created_at' => Carbon::parse($grp['created_at']),
                            'updated_at' => Carbon::parse($grp['updated_at']),
                            'deleted_at' => !empty($grp['deleted_at']) ? Carbon::parse($grp['deleted_at']) : null,
                        ]);
                    } else {
                        if (($grp['version'] ?? 1) >= $existingGroup->version) {
                            $existingGroup->update([
                                'name' => trim($grp['name']),
                                'description' => $grp['description'] ?? null,
                                'status' => $grp['status'] ?? 'active',
                                'version' => ($grp['version'] ?? 1) + 1,
                                'updated_at' => Carbon::parse($grp['updated_at']),
                                'deleted_at' => !empty($grp['deleted_at']) ? Carbon::parse($grp['deleted_at']) : null,
                            ]);
                        } else {
                            $conflicts++;
                        }
                    }

                    if (!empty($grp['members']) && is_array($grp['members'])) {
                        foreach ($grp['members'] as $m) {
                            $mPhone = !empty($m['phone']) ? trim($m['phone']) : null;
                            $isCreator = !empty($m['is_creator']);
                            $linkedUserId = $isCreator ? $user->id : null;
                            if (!$linkedUserId && $mPhone) {
                                $regUser = User::where('phone_number', $mPhone)->first();
                                if ($regUser) {
                                    $linkedUserId = $regUser->id;
                                }
                            }

                            $existingMember = ExpenseGroupMember::withTrashed()->find($m['id']);
                            if (!$existingMember && $mPhone) {
                                $existingMember = ExpenseGroupMember::withTrashed()
                                    ->where('group_id', $existingGroup->id)
                                    ->where('phone', $mPhone)
                                    ->first();
                            }

                            if (!$existingMember) {
                                ExpenseGroupMember::create([
                                    'id' => $m['id'],
                                    'group_id' => $existingGroup->id,
                                    'user_id' => $linkedUserId,
                                    'member_name' => trim($m['member_name']),
                                    'phone' => $mPhone,
                                    'status' => $m['status'] ?? 'active',
                                    'is_creator' => $isCreator,
                                    'joined_at' => !empty($m['joined_at']) ? Carbon::parse($m['joined_at']) : now(),
                                    'version' => 1,
                                ]);
                            }
                        }
                    }

                    $syncedIds['expense_groups'][] = $grp['id'];
                    $pushedCount++;
                }
            }

            // 6. Process Group Expenses, Items & Equal Splits
            if (!empty($data['group_expenses'])) {
                foreach ($data['group_expenses'] as $gExp) {
                    $group = ExpenseGroup::withTrashed()->find($gExp['group_id']);
                    if (!$group) {
                        continue;
                    }

                    $itemsData = $gExp['items'] ?? [];
                    $totalCents = 0;
                    if (!empty($itemsData)) {
                        foreach ($itemsData as $it) {
                            $totalCents += (int) round(((float) $it['price']) * 100);
                        }
                    } else {
                        $totalCents = (int) round(((float) ($gExp['total_amount'] ?? 0)) * 100);
                    }
                    $totalAmount = number_format($totalCents / 100, 2, '.', '');

                    $existingGExp = GroupExpense::withTrashed()->find($gExp['id']);
                    if (!$existingGExp) {
                        $existingGExp = GroupExpense::create([
                            'id' => $gExp['id'],
                            'group_id' => $group->id,
                            'payer_member_id' => $gExp['payer_member_id'],
                            'expense_date' => $gExp['expense_date'],
                            'total_amount' => $totalAmount,
                            'notes' => $gExp['notes'] ?? null,
                            'version' => $gExp['version'] ?? 1,
                            'created_at' => Carbon::parse($gExp['created_at']),
                            'updated_at' => Carbon::parse($gExp['updated_at']),
                            'deleted_at' => !empty($gExp['deleted_at']) ? Carbon::parse($gExp['deleted_at']) : null,
                        ]);

                        foreach ($itemsData as $it) {
                            $cents = (int) round(((float) $it['price']) * 100);
                            GroupExpenseItem::create([
                                'id' => $it['id'] ?? (string) Str::uuid(),
                                'expense_id' => $existingGExp->id,
                                'purpose' => trim($it['purpose']),
                                'price' => number_format($cents / 100, 2, '.', ''),
                            ]);
                        }

                        // Deterministic equal split across active group members
                        $activeMembers = ExpenseGroupMember::where('group_id', $group->id)
                            ->where('status', 'active')
                            ->orderBy('is_creator', 'desc')
                            ->orderBy('created_at', 'asc')
                            ->orderBy('id', 'asc')
                            ->get();

                        $numMembers = $activeMembers->count();
                        $createdSplits = [];
                        if ($numMembers > 0 && $totalCents > 0) {
                            $baseShareCents = intdiv($totalCents, $numMembers);
                            $remainderCents = $totalCents % $numMembers;
                            foreach ($activeMembers as $index => $member) {
                                $memberShareCents = $baseShareCents + ($index < $remainderCents ? 1 : 0);
                                $createdSplits[] = GroupExpenseSplit::create([
                                    'id' => (string) Str::uuid(),
                                    'expense_id' => $existingGExp->id,
                                    'member_id' => $member->id,
                                    'share_amount' => number_format($memberShareCents / 100, 2, '.', ''),
                                ]);
                            }
                        }

                        if (empty($gExp['deleted_at'])) {
                            $payer = ExpenseGroupMember::find($gExp['payer_member_id']);
                            if ($payer && !empty($createdSplits)) {
                                $purposesSummary = collect($itemsData)->pluck('purpose')->filter()->implode(', ');
                                app(GroupExpenseService::class)->syncShareAndUdhaar(
                                    $existingGExp,
                                    $group,
                                    $payer,
                                    $createdSplits,
                                    $purposesSummary
                                );
                            }
                        }
                    } else {
                        if (($gExp['version'] ?? 1) >= $existingGExp->version) {
                            $existingGExp->update([
                                'payer_member_id' => $gExp['payer_member_id'],
                                'expense_date' => $gExp['expense_date'],
                                'total_amount' => $totalAmount,
                                'notes' => $gExp['notes'] ?? null,
                                'version' => ($gExp['version'] ?? 1) + 1,
                                'updated_at' => Carbon::parse($gExp['updated_at']),
                                'deleted_at' => !empty($gExp['deleted_at']) ? Carbon::parse($gExp['deleted_at']) : null,
                            ]);
                            if (!empty($gExp['deleted_at'])) {
                                app(GroupExpenseService::class)->cleanupLinkedRecords($existingGExp->id);
                            }
                        } else {
                            $conflicts++;
                        }
                    }

                    $syncedIds['group_expenses'][] = $gExp['id'];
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

        // Group Expenses matched by user's phone number
        $userPhone = $user->phone_number ? trim($user->phone_number) : null;
        $expenseGroups = ExpenseGroup::with(['activeMembers'])
            ->whereHas('members', function ($q) use ($user, $userPhone) {
                if ($userPhone) {
                    $q->where('phone', $userPhone)->where('status', 'active');
                } else {
                    $q->where('user_id', $user->id)->where('status', 'active');
                }
            })
            ->get();

        $groupIds = $expenseGroups->pluck('id')->toArray();
        $groupExpenses = empty($groupIds)
            ? collect([])
            : GroupExpense::withTrashed()
                ->with(['items', 'splits'])
                ->whereIn('group_id', $groupIds)
                ->get();

        return [
            'server_time' => now()->toIso8601String(),
            'customers' => $customers,
            'customer_transactions' => $transactions,
            'incomes' => $incomes,
            'expenses' => $expenses,
            'expense_categories' => $expenseCategories,
            'income_categories' => $incomeCategories,
            'expense_groups' => $expenseGroups,
            'group_expenses' => $groupExpenses,
        ];
    }
}
