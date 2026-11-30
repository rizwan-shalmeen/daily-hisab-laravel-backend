<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ExpenseGroup;
use App\Models\ExpenseGroupMember;
use App\Services\GroupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GroupMemberController extends Controller
{
    public function __construct(
        protected GroupService $groupService
    ) {}

    /**
     * List members of a group.
     */
    public function index(Request $request, string $groupId): JsonResponse
    {
        $group = ExpenseGroup::findOrFail($groupId);
        $members = ExpenseGroupMember::where('group_id', $group->id)
            ->where('status', 'active')
            ->orderBy('is_creator', 'desc')
            ->orderBy('member_name', 'asc')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $members,
        ]);
    }

    /**
     * Add a member to a group.
     */
    public function store(Request $request, string $groupId): JsonResponse
    {
        $group = ExpenseGroup::findOrFail($groupId);

        $validated = $request->validate([
            'id' => 'nullable|uuid',
            'member_name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:50',
        ]);

        $member = $this->groupService->addMember($group, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Member added successfully.',
            'data' => $member,
        ], 201);
    }

    /**
     * Remove a member from a group.
     */
    public function destroy(Request $request, string $groupId, string $memberId): JsonResponse
    {
        $member = ExpenseGroupMember::where('group_id', $groupId)->findOrFail($memberId);
        $this->groupService->removeMember($member);

        return response()->json([
            'success' => true,
            'message' => 'Member removed successfully.',
        ]);
    }
}
