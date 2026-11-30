<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreExpenseGroupRequest;
use App\Models\ExpenseGroup;
use App\Services\GroupDashboardService;
use App\Services\GroupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExpenseGroupController extends Controller
{
    public function __construct(
        protected GroupService $groupService,
        protected GroupDashboardService $dashboardService
    ) {}

    /**
     * List all groups the current user belongs to by their phone number.
     * Groups are matched purely based on phone number membership across groups.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $userPhone = $user->phone_number ? trim($user->phone_number) : null;

        $query = ExpenseGroup::query();

        if ($userPhone) {
            // Find all groups where a member has this phone number
            $query->whereHas('members', function ($q) use ($userPhone) {
                $q->where('phone', $userPhone)->where('status', 'active');
            });
        } else {
            // Fallback only if user has no phone set yet
            $query->whereHas('members', function ($q) use ($user) {
                $q->where('user_id', $user->id)->where('status', 'active');
            });
        }

        $groups = $query->with(['activeMembers'])
            ->withCount(['expenses'])
            ->orderBy('updated_at', 'desc')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $groups,
        ]);
    }

    /**
     * Store a newly created expense group.
     */
    public function store(StoreExpenseGroupRequest $request): JsonResponse
    {
        $userId = $request->user()->id;
        $group = $this->groupService->createGroup($userId, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Group created successfully.',
            'data' => $group,
        ], 201);
    }

    /**
     * Show a group with its members.
     */
    public function show(Request $request, string $id): JsonResponse
    {
        $group = ExpenseGroup::with(['activeMembers.user', 'creator'])->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $group,
        ]);
    }

    /**
     * Get Group Dashboard Data (Summary metrics, date range filter, member-wise summary, 5 latest expenses).
     */
    public function dashboard(Request $request, string $id): JsonResponse
    {
        $group = ExpenseGroup::findOrFail($id);
        $user = $request->user();

        $fromDate = $request->query('from_date');
        $toDate = $request->query('to_date');

        $data = $this->dashboardService->getDashboardData($group, $user, $fromDate, $toDate);

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Update an expense group.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $group = ExpenseGroup::findOrFail($id);
        
        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'status' => 'nullable|string|in:active,archived,closed',
        ]);

        $group->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Group updated successfully.',
            'data' => $group->fresh(['activeMembers']),
        ]);
    }

    /**
     * Soft delete/archive an expense group.
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $group = ExpenseGroup::findOrFail($id);
        $group->delete();

        return response()->json([
            'success' => true,
            'message' => 'Group deleted successfully.',
        ]);
    }
}
