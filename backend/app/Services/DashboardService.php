<?php

namespace App\Services;

use App\Contracts\Repositories\FinanceRepositoryInterface;
use Illuminate\Support\Facades\Cache;

class DashboardService
{
    public function __construct(
        private readonly FinanceRepositoryInterface $financeRepository
    ) {
    }

    public function getMetrics(bool $includeFinancials): array
    {
        $cacheKey = 'dashboard_metrics_' . ($includeFinancials ? 'full' : 'ops');

        return Cache::remember($cacheKey, now()->addSeconds(30), function () use ($includeFinancials) {
            $payload = [
                'kpis' => $this->financeRepository->getDashboardAggregates($includeFinancials),
            ];

            if ($includeFinancials) {
                $payload['monthly_chart'] = $this->financeRepository->getMonthlyRevenueVsCost(12);
            }

            return $payload;
        });
    }
}
