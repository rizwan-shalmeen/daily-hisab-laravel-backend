<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Committee;
use App\Models\CommitteeMember;
use App\Services\Committee\CommitteeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CommitteeController extends Controller
{
    public function __construct(
        protected CommitteeService $committeeService
    ) {}

    /**
     * List user's committees (Created by Me & Joined by Me).
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        // 1. Created by Me
        $createdCommittees = Committee::where('created_by', $user->id)
            ->with(['creator:id,name,phone_number', 'members'])
            ->withCount(['members', 'periods'])
            ->latest()
            ->get();

        // 2. Joined by Me (where member user_id is user, or normalized phone matches)
        $normalizedPhone = preg_replace('/[^0-9]/', '', (string) $user->phone_number);
        $joinedCommittees = Committee::where('created_by', '!=', $user->id)
            ->whereHas('members', function ($q) use ($user, $normalizedPhone) {
                $q->where('user_id', $user->id);
                if ($normalizedPhone) {
                    $q->orWhere('normalized_mobile_number', $normalizedPhone);
                }
            })
            ->with(['creator:id,name,phone_number', 'members'])
            ->withCount(['members', 'periods'])
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'created_by_me' => $createdCommittees,
                'joined_by_me' => $joinedCommittees,
            ],
        ]);
    }

    /**
     * Create a new committee.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'frequency' => 'required|in:daily,weekly,monthly,yearly',
            'contribution_amount' => 'required|numeric|min:1',
            'currency' => 'nullable|string|max:10',
            'start_date' => 'required|date',
            'due_day_of_period' => 'nullable|integer|min:1|max:31',
            'total_members' => 'required|integer|min:2',
            'total_periods' => 'nullable|integer|min:2',
            'payout_method' => 'required|in:fixed_order,random_draw',
            'joining_method' => 'nullable|in:open,invite_code,approval_required,manual_only',
            'rules_and_notes' => 'nullable|string',
            'join_as_member' => 'nullable|boolean',
            'creator_payout_position' => 'nullable|integer',
            'initial_members' => 'nullable|array',
            'initial_members.*.member_name' => 'required|string|max:255',
            'initial_members.*.mobile_number' => 'nullable|string|max:25',
            'initial_members.*.payout_position' => 'nullable|integer',
        ]);

        $committee = $this->committeeService->createCommittee($request->user(), $validated);

        return response()->json([
            'success' => true,
            'message' => 'Committee created successfully',
            'data' => $committee,
        ], 201);
    }

    /**
     * Show committee details.
     */
    public function show(string $id): JsonResponse
    {
        $committee = Committee::with([
            'creator:id,name,phone_number',
            'members',
            'periods.contributions.member',
            'periods.payout.recipient',
            'draws.selectedMember',
            'activityLogs.user:id,name',
        ])->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $committee,
        ]);
    }

    /**
     * Add member to committee.
     */
    public function addMember(Request $request, string $id): JsonResponse
    {
        $committee = Committee::findOrFail($id);
        $user = $request->user();

        // Only creator or allowed admin can add members manually
        if ($committee->created_by !== $user->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $validated = $request->validate([
            'member_name' => 'required|string|max:255',
            'mobile_number' => 'nullable|string|max:25',
            'payout_position' => 'nullable|integer',
        ]);

        $member = $this->committeeService->addMember($committee, $validated, $user);

        return response()->json([
            'success' => true,
            'message' => 'Member added successfully',
            'data' => $member,
        ], 201);
    }

    /**
     * Self join via invite code or open committee.
     */
    public function join(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'invite_code' => 'required|string',
        ]);

        $committee = Committee::where('invite_code', strtoupper(trim($validated['invite_code'])))->firstOrFail();
        $user = $request->user();

        $member = $this->committeeService->addMember($committee, [
            'user_id' => $user->id,
            'member_name' => $user->name,
            'mobile_number' => $user->phone_number,
            'membership_status' => $committee->joining_method === 'approval_required' ? 'pending_approval' : 'active',
        ], $user);

        return response()->json([
            'success' => true,
            'message' => 'Joined committee successfully',
            'data' => [
                'committee' => $committee,
                'member' => $member,
            ],
        ]);
    }

    /**
     * Record contribution payment.
     */
    public function recordPayment(Request $request, string $id): JsonResponse
    {
        $committee = Committee::findOrFail($id);
        $user = $request->user();

        if ($committee->created_by !== $user->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $validated = $request->validate([
            'contribution_id' => 'required|uuid',
            'amount_paid' => 'required|numeric|min:1',
            'payment_date' => 'nullable|date',
            'payment_method' => 'nullable|string',
            'payment_reference' => 'nullable|string',
            'notes' => 'nullable|string',
        ]);

        $contribution = $this->committeeService->recordContribution($committee, $validated, $user);

        return response()->json([
            'success' => true,
            'message' => 'Payment recorded successfully',
            'data' => $contribution,
        ]);
    }

    /**
     * Run lucky draw for a period.
     */
    public function runDraw(Request $request, string $id, int $period): JsonResponse
    {
        $committee = Committee::findOrFail($id);
        $user = $request->user();

        if ($committee->created_by !== $user->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        try {
            $draw = $this->committeeService->conductDraw($committee, $period, $user);
            return response()->json([
                'success' => true,
                'message' => 'Draw conducted successfully',
                'data' => $draw,
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * Confirm payout to winner / recipient.
     */
    public function confirmPayout(Request $request, string $id, int $period): JsonResponse
    {
        $committee = Committee::findOrFail($id);
        $user = $request->user();

        if ($committee->created_by !== $user->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $validated = $request->validate([
            'payout_date' => 'nullable|date',
            'payment_reference' => 'nullable|string',
            'deductions' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string',
        ]);

        $payout = $this->committeeService->confirmPayout($committee, $period, $validated, $user);

        return response()->json([
            'success' => true,
            'message' => 'Payout confirmed successfully',
            'data' => $payout,
        ]);
    }
}
