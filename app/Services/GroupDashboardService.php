<?php

namespace App\Services;

use App\Models\ExpenseGroup;
use App\Models\ExpenseGroupMember;
use App\Models\GroupExpense;
use App\Models\GroupExpenseSplit;
use Illuminate\Support\Facades\DB;

class GroupDashboardService
{
    /**
     * Compute summary metrics for a group within an optional date range.
     * Summary Cards:
     * 1. Total Group Expenses
     * 2. Your Share (for logged-in user)
     * 3. Your Spending (amount paid by logged-in user)
     * 4. Total Members
     * Member-wise Summary:
     * - Member name
     * - Total paid
     * - Total share
     * - Net balance (+: gets back, -: owes)
     * Recent Expenses:
     * - 5 latest expenses with items summary and payer
     */
    public function getDashboardData(ExpenseGroup $group, $user, ?string $fromDate = null, ?string $toDate = null): array
    {
        $userPhone = null;
        $userId = null;
        if ($user instanceof \App\Models\User) {
            $userPhone = $user->phone_number ? trim($user->phone_number) : null;
            $userId = $user->id;
        } elseif (is_numeric($user)) {
            $userId = (int) $user;
            $foundUser = \App\Models\User::find($userId);
            $userPhone = $foundUser?->phone_number ? trim($foundUser->phone_number) : null;
        }

        // Find current user's member profile in this group ALWAYS BY PHONE NUMBER first
        $currentUserMember = null;
        if ($userPhone) {
            $currentUserMember = ExpenseGroupMember::where('group_id', $group->id)
                ->where('phone', $userPhone)
                ->where('status', 'active')
                ->first();
        }

        // Fallback to user_id if phone didn't match or not set
        if (!$currentUserMember && $userId) {
            $currentUserMember = ExpenseGroupMember::where('group_id', $group->id)
                ->where('user_id', $userId)
                ->where('status', 'active')
                ->first();
        }

        $currentUserMemberId = $currentUserMember ? $currentUserMember->id : null;

        // Base query for expenses in date range
        $expensesQuery = GroupExpense::where('group_id', $group->id);
        if ($fromDate) {
            $expensesQuery->where('expense_date', '>=', $fromDate);
        }
        if ($toDate) {
            $expensesQuery->where('expense_date', '<=', $toDate);
        }

        // Filtered expense IDs
        $expenseIds = (clone $expensesQuery)->pluck('id')->toArray();

        // 1. Total Group Expenses
        $totalGroupExpenses = (clone $expensesQuery)->sum('total_amount');

        // 2. Your Spending (Total paid by current user in date range)
        $yourSpending = 0.00;
        if ($currentUserMemberId) {
            $yourSpending = (clone $expensesQuery)
                ->where('payer_member_id', $currentUserMemberId)
                ->sum('total_amount');
        }

        // 3. Your Share (Sum of splits for current user across filtered expenses)
        $yourShare = 0.00;
        if ($currentUserMemberId && !empty($expenseIds)) {
            $yourShare = GroupExpenseSplit::whereIn('expense_id', $expenseIds)
                ->where('member_id', $currentUserMemberId)
                ->sum('share_amount');
        }

        // 4. Total Members (all active members)
        $activeMembers = ExpenseGroupMember::where('group_id', $group->id)
            ->where('status', 'active')
            ->orderBy('is_creator', 'desc')
            ->orderBy('member_name', 'asc')
            ->get();
        $totalMembersCount = $activeMembers->count();

        // Member-wise Breakdown:
        // Query paid amounts in date range per member
        $paidPerMember = [];
        if (!empty($expenseIds)) {
            $paidRecords = GroupExpense::whereIn('id', $expenseIds)
                ->select('payer_member_id', DB::raw('SUM(total_amount) as total_paid'))
                ->groupBy('payer_member_id')
                ->pluck('total_paid', 'payer_member_id')
                ->toArray();
            $paidPerMember = $paidRecords;
        }

        // Query share amounts in date range per member
        $sharesPerMember = [];
        if (!empty($expenseIds)) {
            $shareRecords = GroupExpenseSplit::whereIn('expense_id', $expenseIds)
                ->select('member_id', DB::raw('SUM(share_amount) as total_share'))
                ->groupBy('member_id')
                ->pluck('total_share', 'member_id')
                ->toArray();
            $sharesPerMember = $shareRecords;
        }

        $memberSummaries = [];
        foreach ($activeMembers as $m) {
            $paid = (float) ($paidPerMember[$m->id] ?? 0);
            $share = (float) ($sharesPerMember[$m->id] ?? 0);
            $netBalance = $paid - $share;

            $memberSummaries[] = [
                'member_id' => $m->id,
                'user_id' => $m->user_id,
                'member_name' => $m->member_name,
                'phone' => $m->phone,
                'is_creator' => (bool) $m->is_creator,
                'is_current_user' => ($currentUserMemberId && $m->id === $currentUserMemberId),
                'total_paid' => number_format($paid, 2, '.', ''),
                'total_share' => number_format($share, 2, '.', ''),
                'net_balance' => number_format($netBalance, 2, '.', ''),
                'status_label' => $netBalance > 0.005 ? 'gets_back' : ($netBalance < -0.005 ? 'owes' : 'settled'),
            ];
        }

        // 5 Latest Expenses
        $recentExpenses = GroupExpense::where('group_id', $group->id)
            ->with(['payer', 'items'])
            ->orderBy('expense_date', 'desc')
            ->orderBy('created_at', 'desc')
            ->take(5)
            ->get()
            ->map(function ($exp) {
                $purposes = $exp->items->pluck('purpose')->filter()->implode(', ');
                return [
                    'id' => $exp->id,
                    'expense_date' => $exp->expense_date->format('Y-m-d'),
                    'total_amount' => $exp->total_amount,
                    'notes' => $exp->notes,
                    'payer_name' => $exp->payer ? $exp->payer->member_name : 'Unknown',
                    'payer_id' => $exp->payer_member_id,
                    'purposes_summary' => $purposes ?: 'General Expense',
                    'items_count' => $exp->items->count(),
                ];
            });

        return [
            'group' => [
                'id' => $group->id,
                'name' => $group->name,
                'description' => $group->description,
                'status' => $group->status,
                'created_by' => $group->created_by,
                'is_creator' => ($group->created_by === $userId),
            ],
            'current_user_member_id' => $currentUserMemberId,
            'date_filter' => [
                'from_date' => $fromDate,
                'to_date' => $toDate,
            ],
            'summary' => [
                'total_group_expenses' => number_format((float) $totalGroupExpenses, 2, '.', ''),
                'your_share' => number_format((float) $yourShare, 2, '.', ''),
                'your_spending' => number_format((float) $yourSpending, 2, '.', ''),
                'your_net_balance' => number_format((float) ($yourSpending - $yourShare), 2, '.', ''),
                'total_members' => $totalMembersCount,
            ],
            'members' => $memberSummaries,
            'recent_expenses' => $recentExpenses,
        ];
    }
}
