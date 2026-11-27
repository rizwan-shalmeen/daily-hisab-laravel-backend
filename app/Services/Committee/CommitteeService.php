<?php

namespace App\Services\Committee;

use App\Models\Committee;
use App\Models\CommitteeActivityLog;
use App\Models\CommitteeContribution;
use App\Models\CommitteeDraw;
use App\Models\CommitteeMember;
use App\Models\CommitteePayout;
use App\Models\CommitteePeriod;
use App\Models\User;
use App\Services\User\UserSyncService;
use App\Jobs\SendUserNotificationJob;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CommitteeService
{
    /**
     * Generate a unique 6-digit numeric invite code.
     */
    private function generateInviteCode(): string
    {
        do {
            $code = str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
        } while (Committee::where('invite_code', $code)->exists());

        return $code;
    }

    /**
     * Create a new Committee and automatically initialize its periods.
     */
    public function createCommittee(User $user, array $data): Committee
    {
        return DB::transaction(function () use ($user, $data) {
            $inviteCode = $this->generateInviteCode();

            $committee = Committee::create([
                'id' => $data['id'] ?? (string) Str::uuid(),
                'created_by' => $user->id,
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'frequency' => $data['frequency'] ?? 'monthly',
                'contribution_amount' => $data['contribution_amount'],
                'currency' => $data['currency'] ?? 'PKR',
                'start_date' => $data['start_date'],
                'due_day_of_period' => $data['due_day_of_period'] ?? 1,
                'total_members' => $data['total_members'],
                'total_periods' => $data['total_periods'] ?? $data['total_members'],
                'payout_method' => $data['payout_method'] ?? 'fixed_order',
                'joining_method' => $data['joining_method'] ?? 'invite_code',
                'invite_code' => $inviteCode,
                'rules_and_notes' => $data['rules_and_notes'] ?? null,
                'status' => $data['status'] ?? 'open_for_joining',
            ]);

            // Add Creator as a member if requested
            if (!empty($data['join_as_member'])) {
                $this->addMember($committee, [
                    'user_id' => $user->id,
                    'member_name' => $user->name,
                    'mobile_number' => $user->phone_number,
                    'is_creator_member' => true,
                    'payout_position' => $data['creator_payout_position'] ?? null,
                    'membership_status' => 'active',
                ], $user);
            }

            // Generate Periods (e.g. Month 1, Month 2, or Week 1, Week 2...)
            $startDate = Carbon::parse($committee->start_date);
            $totalMembers = $committee->total_members;
            $contributionAmount = $committee->contribution_amount;

            for ($i = 1; $i <= $committee->total_periods; $i++) {
                $periodStart = clone $startDate;
                $periodDue = clone $startDate;

                if ($committee->frequency === 'daily') {
                    $periodStart->addDays($i - 1);
                    $periodDue->addDays($i - 1);
                } elseif ($committee->frequency === 'weekly') {
                    $periodStart->addWeeks($i - 1);
                    $periodDue->addWeeks($i - 1)->addDays($committee->due_day_of_period - 1);
                } elseif ($committee->frequency === 'yearly') {
                    $periodStart->addYears($i - 1);
                    $periodDue->addYears($i - 1);
                    $day = min((int) $committee->due_day_of_period, $periodDue->daysInMonth);
                    $periodDue->day($day);
                } else {
                    // monthly
                    $periodStart->addMonthsNoOverflow($i - 1);
                    $periodDue->addMonthsNoOverflow($i - 1);
                    $day = min((int) $committee->due_day_of_period, $periodDue->daysInMonth);
                    $periodDue->day($day);
                }

                $period = CommitteePeriod::create([
                    'id' => (string) Str::uuid(),
                    'committee_id' => $committee->id,
                    'period_number' => $i,
                    'start_date' => $periodStart->toDateString(),
                    'due_date' => $periodDue->toDateString(),
                    'target_amount' => $totalMembers * $contributionAmount,
                    'total_collected' => 0.00,
                    'status' => $i === 1 ? 'in_progress' : 'upcoming',
                ]);

                // Create placeholder payout for each period
                CommitteePayout::create([
                    'id' => (string) Str::uuid(),
                    'committee_id' => $committee->id,
                    'period_id' => $period->id,
                    'period_number' => $i,
                    'recipient_member_id' => null, // selected later or fixed
                    'total_collected' => 0.00,
                    'deductions' => 0.00,
                    'net_payout_amount' => $totalMembers * $contributionAmount,
                    'status' => 'scheduled',
                ]);
            }

            // Add any additional initial members provided during committee creation
            if (!empty($data['initial_members']) && is_array($data['initial_members'])) {
                foreach ($data['initial_members'] as $m) {
                    if (!empty($m['member_name'])) {
                        $this->addMember($committee, [
                            'member_name' => trim($m['member_name']),
                            'mobile_number' => $m['mobile_number'] ?? null,
                            'payout_position' => $m['payout_position'] ?? null,
                            'membership_status' => 'active',
                        ], $user);
                    }
                }
            }

            CommitteeActivityLog::create([
                'id' => (string) Str::uuid(),
                'committee_id' => $committee->id,
                'user_id' => $user->id,
                'action' => 'created',
                'description' => "Committee '{$committee->name}' created with {$committee->total_members} members ({$committee->frequency}).",
            ]);

            return $committee->load(['creator', 'members', 'periods']);
        });
    }

    /**
     * Add member to committee (Manual or Join Request).
     */
    public function addMember(Committee $committee, array $data, ?User $actor = null): CommitteeMember
    {
        return DB::transaction(function () use ($committee, $data, $actor) {
            $normalizedPhone = null;
            if (!empty($data['mobile_number'])) {
                $normalizedPhone = preg_replace('/[^0-9]/', '', $data['mobile_number']);
            }

            // Check duplicate
            $existing = CommitteeMember::where('committee_id', $committee->id)
                ->where(function ($q) use ($data, $normalizedPhone) {
                    if (!empty($data['user_id'])) {
                        $q->where('user_id', $data['user_id']);
                    }
                    if ($normalizedPhone) {
                        $q->orWhere('normalized_mobile_number', $normalizedPhone);
                    }
                })
                ->whereNull('deleted_at')
                ->first();

            if ($existing) {
                return $existing;
            }

            // If user_id is not given, find or automatically register user by normalized phone
            $userId = $data['user_id'] ?? null;
            $normalizedMobile = null;
            if (!empty($data['mobile_number'])) {
                $userRecord = UserSyncService::findOrCreateByPhone($data['mobile_number'], $data['member_name']);
                if ($userRecord) {
                    $userId = $userRecord->id;
                    $normalizedMobile = $userRecord->phone_number;
                }
            } elseif ($userId) {
                $userRecord = User::find($userId);
                $normalizedMobile = $userRecord?->phone_number;
            }

            $member = CommitteeMember::create([
                'id' => $data['id'] ?? (string) Str::uuid(),
                'committee_id' => $committee->id,
                'user_id' => $userId,
                'member_name' => $data['member_name'],
                'mobile_number' => $normalizedMobile ?: ($data['mobile_number'] ?? null),
                'normalized_mobile_number' => $normalizedPhone,
                'membership_status' => $data['membership_status'] ?? 'active',
                'is_creator_member' => !empty($data['is_creator_member']),
                'payout_position' => $data['payout_position'] ?? null,
                'joined_at' => now(),
                'invited_by' => $actor ? $actor->id : null,
                'approved_by' => $actor ? $actor->id : null,
            ]);

            // Assign payout slot if fixed order
            if ($member->payout_position) {
                CommitteePayout::where('committee_id', $committee->id)
                    ->where('period_number', $member->payout_position)
                    ->update(['recipient_member_id' => $member->id]);
            }

            // Generate Contribution records for all existing periods for this new member
            $periods = CommitteePeriod::where('committee_id', $committee->id)->get();
            foreach ($periods as $p) {
                CommitteeContribution::firstOrCreate([
                    'committee_member_id' => $member->id,
                    'period_id' => $p->id,
                ], [
                    'id' => (string) Str::uuid(),
                    'committee_id' => $committee->id,
                    'period_number' => $p->period_number,
                    'due_date' => $p->due_date,
                    'amount_due' => $committee->contribution_amount,
                    'amount_paid' => 0.00,
                    'status' => 'pending',
                ]);
            }

            CommitteeActivityLog::create([
                'id' => (string) Str::uuid(),
                'committee_id' => $committee->id,
                'user_id' => $actor?->id,
                'action' => 'member_added',
                'description' => "Member '{$member->member_name}' added to committee.",
            ]);

            // Dispatch background notification (Email & Firebase Push) if user exists
            if ($member->user_id && (!$actor || $actor->id !== $member->user_id)) {
                SendUserNotificationJob::dispatch(
                    $member->user_id,
                    "Added to Committee: {$committee->name}",
                    "Assalam-o-Alaikum {$member->member_name}! You have been added as a member in '{$committee->name}' on Daily Hisab.",
                    [
                        'Committee Name' => $committee->name,
                        'Contribution' => "Rs. " . number_format($committee->contribution_amount) . " / {$committee->frequency}",
                        'Total Members' => $committee->total_members,
                        'Start Date' => $committee->start_date,
                    ],
                    [
                        'type' => 'committee_member_added',
                        'committee_id' => $committee->id,
                    ]
                );
            }

            return $member;
        });
    }

    /**
     * Record contribution / payment.
     */
    public function recordContribution(Committee $committee, array $data, User $actor): CommitteeContribution
    {
        return DB::transaction(function () use ($committee, $data, $actor) {
            $contribution = CommitteeContribution::where('committee_id', $committee->id)
                ->where('id', $data['contribution_id'])
                ->firstOrFail();

            $paid = (float) $data['amount_paid'];
            $due = (float) $contribution->amount_due;
            $newTotalPaid = (float) $contribution->amount_paid + $paid;

            $status = 'paid';
            if ($newTotalPaid < $due) {
                $status = 'partially_paid';
            }

            $contribution->update([
                'amount_paid' => $newTotalPaid,
                'payment_date' => $data['payment_date'] ?? now()->toDateString(),
                'payment_method' => $data['payment_method'] ?? 'cash',
                'payment_reference' => $data['payment_reference'] ?? null,
                'status' => $status,
                'recorded_by' => $actor->id,
                'verified_by' => $actor->id,
                'notes' => $data['notes'] ?? $contribution->notes,
            ]);

            // Update Period total collected
            $period = CommitteePeriod::find($contribution->period_id);
            if ($period) {
                $totalCollected = CommitteeContribution::where('period_id', $period->id)->sum('amount_paid');
                $period->update(['total_collected' => $totalCollected]);

                // Update payout total_collected as well
                CommitteePayout::where('period_id', $period->id)->update([
                    'total_collected' => $totalCollected,
                    'net_payout_amount' => $totalCollected, // actual cash collected
                ]);
            }

            CommitteeActivityLog::create([
                'id' => (string) Str::uuid(),
                'committee_id' => $committee->id,
                'user_id' => $actor->id,
                'action' => 'contribution_recorded',
                'description' => "Payment of Rs. {$paid} recorded for member {$contribution->member?->member_name} (Period {$contribution->period_number}).",
            ]);

            // Notify member about payment recorded
            if ($contribution->member?->user_id && $contribution->member->user_id !== $actor->id) {
                SendUserNotificationJob::dispatch(
                    $contribution->member->user_id,
                    "Payment Received: Rs. " . number_format($paid),
                    "Your payment of Rs. " . number_format($paid) . " for Period {$contribution->period_number} in '{$committee->name}' has been successfully recorded.",
                    [
                        'Committee' => $committee->name,
                        'Period' => "Period #{$contribution->period_number}",
                        'Amount Paid' => "Rs. " . number_format($paid),
                        'Total Paid for Period' => "Rs. " . number_format($newTotalPaid),
                        'Status' => strtoupper($status),
                    ],
                    [
                        'type' => 'committee_payment_recorded',
                        'committee_id' => $committee->id,
                    ]
                );
            }

            return $contribution->fresh(['member', 'period']);
        });
    }

    /**
     * Conduct a Random Draw for a period.
     */
    public function conductDraw(Committee $committee, int $periodNumber, User $actor): CommitteeDraw
    {
        return DB::transaction(function () use ($committee, $periodNumber, $actor) {
            // Check if already drawn
            $existing = CommitteeDraw::where('committee_id', $committee->id)
                ->where('period_number', $periodNumber)
                ->first();
            if ($existing) {
                return $existing;
            }

            $period = CommitteePeriod::where('committee_id', $committee->id)
                ->where('period_number', $periodNumber)
                ->firstOrFail();

            // Find members who haven't won yet
            $previousWinners = CommitteePayout::where('committee_id', $committee->id)
                ->whereNotNull('recipient_member_id')
                ->where('period_number', '<', $periodNumber)
                ->pluck('recipient_member_id')
                ->toArray();

            $eligibleMembers = CommitteeMember::where('committee_id', $committee->id)
                ->where('membership_status', 'active')
                ->whereNotIn('id', $previousWinners)
                ->get();

            if ($eligibleMembers->isEmpty()) {
                throw new \Exception('No eligible members remaining for this draw.');
            }

            // Pick random winner
            $winner = $eligibleMembers->random();

            $draw = CommitteeDraw::create([
                'id' => (string) Str::uuid(),
                'committee_id' => $committee->id,
                'period_id' => $period->id,
                'period_number' => $periodNumber,
                'selected_member_id' => $winner->id,
                'eligible_member_ids' => $eligibleMembers->pluck('id')->toArray(),
                'draw_date' => now(),
                'conducted_by' => $actor->id,
                'draw_method' => 'random_server',
            ]);

            // Assign recipient on Payout
            CommitteePayout::where('period_id', $period->id)->update([
                'recipient_member_id' => $winner->id,
                'status' => 'pending',
            ]);

            CommitteeActivityLog::create([
                'id' => (string) Str::uuid(),
                'committee_id' => $committee->id,
                'user_id' => $actor->id,
                'action' => 'draw_conducted',
                'description' => "Period {$periodNumber} Lucky Draw winner is {$winner->member_name}.",
            ]);

            // Notify winner and committee members about draw result
            if ($winner->user_id) {
                SendUserNotificationJob::dispatch(
                    $winner->user_id,
                    "🎉 Congratulations! You Won the Lucky Draw",
                    "You have been selected as the winner for Period {$periodNumber} in '{$committee->name}'! Payout amount: Rs. " . number_format($period->target_amount),
                    [
                        'Committee' => $committee->name,
                        'Winner' => $winner->member_name,
                        'Period' => "Period #{$periodNumber}",
                        'Estimated Payout' => "Rs. " . number_format($period->target_amount),
                    ],
                    [
                        'type' => 'committee_draw_won',
                        'committee_id' => $committee->id,
                    ]
                );
            }

            return $draw->load('selectedMember');
        });
    }

    /**
     * Confirm payout to recipient.
     */
    public function confirmPayout(Committee $committee, int $periodNumber, array $data, User $actor): CommitteePayout
    {
        return DB::transaction(function () use ($committee, $periodNumber, $data, $actor) {
            $payout = CommitteePayout::where('committee_id', $committee->id)
                ->where('period_number', $periodNumber)
                ->firstOrFail();

            $payout->update([
                'status' => 'paid',
                'payout_date' => $data['payout_date'] ?? now()->toDateString(),
                'payment_reference' => $data['payment_reference'] ?? null,
                'deductions' => $data['deductions'] ?? 0.00,
                'net_payout_amount' => (float) $payout->total_collected - (float) ($data['deductions'] ?? 0),
                'confirmed_by' => $actor->id,
                'confirmed_at' => now(),
                'notes' => $data['notes'] ?? $payout->notes,
            ]);

            CommitteeActivityLog::create([
                'id' => (string) Str::uuid(),
                'committee_id' => $committee->id,
                'user_id' => $actor->id,
                'action' => 'payout_confirmed',
                'description' => "Payout of Rs. {$payout->net_payout_amount} confirmed to {$payout->recipient?->member_name}.",
            ]);

            return $payout->fresh(['recipient', 'period']);
        });
    }
}
