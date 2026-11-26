<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SyncPushRequest;
use App\Models\SyncLog;
use App\Services\Synchronization\SynchronizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SyncController extends Controller
{
    public function __construct(
        protected SynchronizationService $syncService
    ) {}

    public function push(SyncPushRequest $request): JsonResponse
    {
        $result = $this->syncService->push(
            $request->user(),
            $request->validated(),
            $request->ip()
        );

        return response()->json([
            'success' => true,
            'message' => 'Sync push processed successfully',
            'data' => $result,
        ]);
    }

    public function pull(Request $request): JsonResponse
    {
        $result = $this->syncService->pull(
            $request->user(),
            $request->query('since')
        );

        return response()->json([
            'success' => true,
            'message' => 'Sync pull data retrieved successfully',
            'data' => $result,
        ]);
    }

    public function status(Request $request): JsonResponse
    {
        $lastLog = SyncLog::where('user_id', $request->user()->id)->latest()->first();

        return response()->json([
            'success' => true,
            'message' => 'Sync status retrieved',
            'data' => [
                'last_sync_at' => $lastLog?->created_at?->toIso8601String(),
                'last_status' => $lastLog?->status ?? 'never_synced',
                'records_pushed' => $lastLog?->records_pushed ?? 0,
                'server_time' => now()->toIso8601String(),
            ],
        ]);
    }
}
