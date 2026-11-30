<?php

namespace App\Services;

use App\Models\ExpenseGroup;
use App\Models\ExpenseGroupMember;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class GroupService
{
    /**
     * Create a new group and automatically register the creator as a member.
     * Prevents duplicate phone numbers within the group.
     */
    public function createGroup(int $userId, array $data): ExpenseGroup
    {
        return DB::transaction(function () use ($userId, $data) {
            $user = User::findOrFail($userId);

            $groupId = $data['id'] ?? (string) Str::uuid();

            $group = ExpenseGroup::create([
                'id' => $groupId,
                'created_by' => $userId,
                'name' => trim($data['name']),
                'description' => $data['description'] ?? null,
                'status' => 'active',
                'version' => 1,
            ]);

            // Track phone numbers to prevent duplicates inside the group
            $seenPhones = [];

            // 1. Automatically register the creator as a group member
            $creatorPhone = $user->phone_number ? trim($user->phone_number) : null;
            if ($creatorPhone) {
                $seenPhones[$creatorPhone] = true;
            }

            ExpenseGroupMember::create([
                'id' => (string) Str::uuid(),
                'group_id' => $group->id,
                'user_id' => $user->id,
                'member_name' => $user->name,
                'phone' => $creatorPhone,
                'status' => 'active',
                'is_creator' => true,
                'joined_at' => now(),
                'version' => 1,
            ]);

            // 2. Add members provided in the request
            $members = $data['members'] ?? [];
            foreach ($members as $m) {
                $mName = trim($m['member_name'] ?? $m['name'] ?? '');
                $mPhone = !empty($m['phone']) ? trim($m['phone']) : null;

                if (empty($mName)) {
                    continue;
                }

                // Disallow duplicate phone within the same group
                if ($mPhone) {
                    if (isset($seenPhones[$mPhone])) {
                        continue; // skip duplicate or throw if strict
                    }
                    $seenPhones[$mPhone] = true;
                }

                // Check if this phone belongs to an existing registered user
                $linkedUserId = null;
                if ($mPhone) {
                    $regUser = User::where('phone_number', $mPhone)->first();
                    if ($regUser) {
                        $linkedUserId = $regUser->id;
                    }
                }

                ExpenseGroupMember::create([
                    'id' => $m['id'] ?? (string) Str::uuid(),
                    'group_id' => $group->id,
                    'user_id' => $linkedUserId,
                    'member_name' => $mName,
                    'phone' => $mPhone,
                    'status' => 'active',
                    'is_creator' => false,
                    'joined_at' => now(),
                    'version' => 1,
                ]);
            }

            return $group->load(['activeMembers', 'creator']);
        });
    }

    /**
     * Add a single member to an existing group.
     */
    public function addMember(ExpenseGroup $group, array $data): ExpenseGroupMember
    {
        $mName = trim($data['member_name'] ?? $data['name'] ?? '');
        $mPhone = !empty($data['phone']) ? trim($data['phone']) : null;

        if (empty($mName)) {
            throw new InvalidArgumentException("Member name is required.");
        }

        if ($mPhone) {
            $exists = ExpenseGroupMember::where('group_id', $group->id)
                ->where('phone', $mPhone)
                ->where('status', 'active')
                ->exists();
            if ($exists) {
                throw new InvalidArgumentException("A member with phone {$mPhone} already exists in this group.");
            }
        }

        $linkedUserId = null;
        if ($mPhone) {
            $regUser = User::where('phone_number', $mPhone)->first();
            if ($regUser) {
                $linkedUserId = $regUser->id;
            }
        }

        return ExpenseGroupMember::create([
            'id' => $data['id'] ?? (string) Str::uuid(),
            'group_id' => $group->id,
            'user_id' => $linkedUserId,
            'member_name' => $mName,
            'phone' => $mPhone,
            'status' => 'active',
            'is_creator' => false,
            'joined_at' => now(),
            'version' => 1,
        ]);
    }

    /**
     * Remove member (soft delete or set status removed).
     */
    public function removeMember(ExpenseGroupMember $member): void
    {
        if ($member->is_creator) {
            throw new InvalidArgumentException("Group creator cannot be removed.");
        }
        $member->update(['status' => 'removed']);
        $member->delete();
    }
}
