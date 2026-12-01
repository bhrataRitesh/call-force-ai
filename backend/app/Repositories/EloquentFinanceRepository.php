<?php

namespace App\Repositories;

use App\Contracts\Repositories\FinanceRepositoryInterface;
use App\DTOs\FinanceFilterDTO;
use App\Models\CallTransaction;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EloquentFinanceRepository implements FinanceRepositoryInterface
{
    public function getDashboardAggregates(bool $includeFinancials): array
    {
        $orgStats = DB::table('organizations')
            ->whereNull('deleted_at')
            ->selectRaw("
                COUNT(CASE WHEN status = 'active' THEN 1 END) as active_organizations,
                COUNT(CASE WHEN status = 'inactive' THEN 1 END) as inactive_organizations
            ")
            ->first();

        $activeAgents = DB::table('agents')
            ->where('status', 'active')
            ->count();

        $monthStart = now()->startOfMonth()->toDateTimeString();

        $callStats = DB::table('call_transactions')
            ->selectRaw(
                'COUNT(CASE WHEN created_at >= ? THEN 1 END) as calls_this_month,
                 COALESCE(SUM(revenue), 0) as total_revenue,
                 COALESCE(SUM(cost), 0) as total_cost,
                 COALESCE(SUM(revenue - cost), 0) as net_profit',
                [$monthStart]
            )
            ->first();

        $kpis = [
            'active_organizations' => (int) ($orgStats->active_organizations ?? 0),
            'inactive_organizations' => (int) ($orgStats->inactive_organizations ?? 0),
            'active_agents' => (int) $activeAgents,
            'calls_this_month' => (int) ($callStats->calls_this_month ?? 0),
        ];

        if ($includeFinancials) {
            $revenue = (float) ($callStats->total_revenue ?? 0);
            $cost = (float) ($callStats->total_cost ?? 0);
            $profit = (float) ($callStats->net_profit ?? 0);

            $kpis['total_revenue'] = round($revenue, 2);
            $kpis['total_cost'] = round($cost, 2);
            $kpis['net_profit'] = round($profit, 2);
            $kpis['margin_pct'] = $revenue > 0 ? round(($profit / $revenue) * 100, 2) : 0.0;
        }

        return $kpis;
    }

    public function getMonthlyRevenueVsCost(int $months = 12): Collection
    {
        $driver = DB::connection()->getDriverName();
        $monthExpr = match ($driver) {
            'pgsql' => "TO_CHAR(DATE_TRUNC('month', created_at), 'YYYY-MM')",
            'mysql', 'mariadb' => "DATE_FORMAT(created_at, '%Y-%m')",
            default => "strftime('%Y-%m', created_at)",
        };

        $since = now()->subMonths($months - 1)->startOfMonth()->toDateTimeString();

        return DB::table('call_transactions')
            ->where('created_at', '>=', $since)
            ->selectRaw("{$monthExpr} as month, COALESCE(SUM(revenue), 0) as revenue, COALESCE(SUM(cost), 0) as cost, COUNT(*) as calls")
            ->groupByRaw($monthExpr)
            ->orderBy('month')
            ->get()
            ->map(fn ($row) => [
                'month' => $row->month,
                'revenue' => round((float) $row->revenue, 2),
                'cost' => round((float) $row->cost, 2),
                'profit' => round((float) $row->revenue - (float) $row->cost, 2),
                'calls' => (int) $row->calls,
            ]);
    }

    public function getLedgerSummary(FinanceFilterDTO $filter): array
    {
        $totals = $this->filteredQuery($filter)
            ->selectRaw('
                COUNT(*) as total_calls,
                COALESCE(SUM(cost), 0) as total_cost,
                COALESCE(SUM(revenue), 0) as total_revenue,
                COALESCE(SUM(revenue - cost), 0) as net_profit
            ')
            ->first();

        $revenue = (float) ($totals->total_revenue ?? 0);
        $cost = (float) ($totals->total_cost ?? 0);
        $profit = (float) ($totals->net_profit ?? 0);

        return [
            'total_calls' => (int) ($totals->total_calls ?? 0),
            'total_cost' => round($cost, 4),
            'total_revenue' => round($revenue, 4),
            'net_profit' => round($profit, 4),
            'margin_pct' => $revenue > 0 ? round(($profit / $revenue) * 100, 2) : 0.0,
        ];
    }

    public function getPaginatedLedger(FinanceFilterDTO $filter): LengthAwarePaginator
    {
        return $this->filteredQuery($filter)
            ->with(['organization:id,name,slug', 'agent:id,name'])
            ->selectRaw('call_transactions.*, (revenue - cost) as profit')
            ->orderByDesc('id')
            ->paginate($filter->perPage);
    }

    public function chunkLedgerForExport(FinanceFilterDTO $filter, callable $callback): void
    {
        $this->filteredQuery($filter)
            ->with(['organization:id,name', 'agent:id,name'])
            ->selectRaw('call_transactions.*, (revenue - cost) as profit')
            ->orderBy('id')
            ->chunk(1000, $callback);
    }

    public function getOrganizationSummary(FinanceFilterDTO $filter): Collection
    {
        $query = DB::table('call_transactions')
            ->join('organizations', 'organizations.id', '=', 'call_transactions.organization_id')
            ->selectRaw('
                organizations.id as organization_id,
                organizations.name as organization_name,
                organizations.slug as organization_slug,
                COUNT(call_transactions.id) as total_calls,
                COALESCE(SUM(call_transactions.cost), 0) as total_cost,
                COALESCE(SUM(call_transactions.revenue), 0) as total_revenue,
                COALESCE(SUM(call_transactions.revenue - call_transactions.cost), 0) as profit
            ')
            ->groupBy('organizations.id', 'organizations.name', 'organizations.slug');

        if ($filter->dateFrom) {
            $query->whereDate('call_transactions.created_at', '>=', $filter->dateFrom);
        }

        if ($filter->dateTo) {
            $query->whereDate('call_transactions.created_at', '<=', $filter->dateTo);
        }

        if ($filter->profitStatus === 'profit') {
            $query->havingRaw('SUM(call_transactions.revenue - call_transactions.cost) > 0');
        } elseif ($filter->profitStatus === 'loss') {
            $query->havingRaw('SUM(call_transactions.revenue - call_transactions.cost) < 0');
        }

        return $query->orderByDesc('profit')->get()->map(function ($row) {
            $revenue = (float) $row->total_revenue;
            $cost = (float) $row->total_cost;
            $profit = (float) $row->profit;

            return [
                'organization_id' => (int) $row->organization_id,
                'organization_name' => $row->organization_name,
                'organization_slug' => $row->organization_slug,
                'total_calls' => (int) $row->total_calls,
                'total_cost' => round($cost, 4),
                'total_revenue' => round($revenue, 4),
                'profit' => round($profit, 4),
                'margin_pct' => $revenue > 0 ? round(($profit / $revenue) * 100, 2) : 0.0,
            ];
        });
    }

    private function filteredQuery(FinanceFilterDTO $filter): Builder
    {
        $query = CallTransaction::query();

        if ($filter->organizationId) {
            $query->where('organization_id', $filter->organizationId);
        }

        if ($filter->agentId) {
            $query->where('agent_id', $filter->agentId);
        }

        if ($filter->dateFrom) {
            $query->whereDate('created_at', '>=', $filter->dateFrom);
        }

        if ($filter->dateTo) {
            $query->whereDate('created_at', '<=', $filter->dateTo);
        }

        if ($filter->profitStatus === 'profit') {
            $query->whereRaw('revenue > cost');
        } elseif ($filter->profitStatus === 'loss') {
            $query->whereRaw('revenue < cost');
        }

        return $query;
    }
}
