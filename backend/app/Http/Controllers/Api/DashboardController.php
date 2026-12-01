<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardService $dashboardService
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $includeFinancials = $request->user()->hasRole(
            UserRole::SUPER_ADMIN->value,
            UserRole::FINANCE->value
        );

        return response()->json(
            $this->dashboardService->getMetrics($includeFinancials)
        );
    }
}
