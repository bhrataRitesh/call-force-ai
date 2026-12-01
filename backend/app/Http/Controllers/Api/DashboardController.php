<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $canSeeFinance = $user->hasRole('super_admin', 'finance');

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

        $payload = [
            'kpis' => [
                'active_organizations' => (int) ($orgStats->active_organizations ?? 0),
                'inactive_organizations' => (int) ($orgStats->inactive_organizations ?? 0),
                'active_agents' => (int) $activeAgents,
                'calls_this_month' => (int) ($callStats->calls_this_month ?? 0),
            ],
        ];

        if ($canSeeFinance) {
            $revenue = (float) ($callStats->total_revenue ?? 0);
            $cost = (float) ($callStats->total_cost ?? 0);
            $profit = (float) ($callStats->net_profit ?? 0);
            $marginPct = $revenue > 0 ? round(($profit / $revenue) * 100, 2) : 0.0;

            $payload['kpis']['total_revenue'] = round($revenue, 2);
            $payload['kpis']['total_cost'] = round($cost, 2);
            $payload['kpis']['net_profit'] = round($profit, 2);
            $payload['kpis']['margin_pct'] = $marginPct;

            $driver = DB::connection()->getDriverName();
            $monthExpr = match ($driver) {
                'pgsql' => "TO_CHAR(DATE_TRUNC('month', created_at), 'YYYY-MM')",
                'mysql', 'mariadb' => "DATE_FORMAT(created_at, '%Y-%m')",
                default => "strftime('%Y-%m', created_at)",
            };

            $since = now()->subMonths(11)->startOfMonth()->toDateTimeString();

            $monthly = DB::table('call_transactions')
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

            $payload['monthly_chart'] = $monthly;
        }

        return response()->json($payload);
    }
}
