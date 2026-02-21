<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RiskHold;
use App\Services\CryptoBalanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RiskHoldController extends Controller
{
    public function __construct(
        private readonly CryptoBalanceService $balanceService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $holds = RiskHold::with(['transaction', 'wallet'])
            ->where('is_released', false)
            ->orderByDesc('created_at')
            ->paginate((int) $request->query('per_page', 20));

        return response()->json([
            'success' => true,
            'data' => $holds,
        ]);
    }

    public function release(Request $request, int $holdId): JsonResponse
    {
        $releasedBy = $request->input('released_by', 'admin');

        $this->balanceService->releaseHold($holdId, $releasedBy);

        return response()->json([
            'success' => true,
            'message' => 'Hold released successfully',
        ]);
    }

    public function releaseExpired(): JsonResponse
    {
        $count = $this->balanceService->releaseExpiredHolds();

        return response()->json([
            'success' => true,
            'message' => "Released {$count} expired holds",
            'released_count' => $count,
        ]);
    }
}
