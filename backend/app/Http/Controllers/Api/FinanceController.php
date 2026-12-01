<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SendMonthlyFinanceReportJob;
use App\Models\CallTransaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceController extends Controller
{
    public function ledger(Request $request): JsonResponse
    {
        $baseQuery = $this->filteredLedgerQuery($request);

        $totals = (clone $baseQuery)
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
        $marginPct = $revenue > 0 ? round(($profit / $revenue) * 100, 2) : 0.0;

        $perPage = min(max($request->integer('per_page', 20), 1), 100);

        $rows = $baseQuery
            ->with(['organization:id,name,slug', 'agent:id,name'])
            ->selectRaw('call_transactions.*, (revenue - cost) as profit')
            ->orderByDesc('id')
            ->paginate($perPage);

        return response()->json([
            'summary' => [
                'total_calls' => (int) ($totals->total_calls ?? 0),
                'total_cost' => round($cost, 4),
                'total_revenue' => round($revenue, 4),
                'net_profit' => round($profit, 4),
                'margin_pct' => $marginPct,
            ],
            'ledger' => $rows,
        ]);
    }

    public function exportLedger(Request $request): StreamedResponse
    {
        $query = $this->filteredLedgerQuery($request)
            ->with(['organization:id,name', 'agent:id,name'])
            ->selectRaw('call_transactions.*, (revenue - cost) as profit')
            ->orderBy('id');

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['ID', 'Organization', 'Agent', 'Direction', 'Call Type', 'Duration (s)', 'Cost', 'Revenue', 'Profit/Loss', 'Status', 'Timestamp']);

            $query->chunk(1000, function ($rows) use ($handle) {
                foreach ($rows as $row) {
                    fputcsv($handle, [
                        $row->id,
                        $row->organization?->name ?? '',
                        $row->agent?->name ?? '',
                        $row->direction,
                        $row->call_type,
                        $row->duration_seconds,
                        $row->cost,
                        $row->revenue,
                        round((float) $row->revenue - (float) $row->cost, 4),
                        $row->status,
                        $row->created_at?->toIso8601String(),
                    ]);
                }
            });

            fclose($handle);
        }, 'finance-ledger.csv', ['Content-Type' => 'text/csv']);
    }

    public function orgSummary(Request $request): JsonResponse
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

        if ($dateFrom = $request->string('date_from')->toString()) {
            $query->whereDate('call_transactions.created_at', '>=', $dateFrom);
        }

        if ($dateTo = $request->string('date_to')->toString()) {
            $query->whereDate('call_transactions.created_at', '<=', $dateTo);
        }

        $profitStatus = $request->string('profit_status')->toString();
        if ($profitStatus === 'profit') {
            $query->havingRaw('SUM(call_transactions.revenue - call_transactions.cost) > 0');
        } elseif ($profitStatus === 'loss') {
            $query->havingRaw('SUM(call_transactions.revenue - call_transactions.cost) < 0');
        }

        $rows = $query->orderByDesc('profit')->get()->map(function ($row) {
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

        return response()->json([
            'organizations' => $rows,
        ]);
    }

    public function dispatchMonthlyReport(Request $request): JsonResponse
    {
        $month = $request->string('month')->toString() ?: now()->format('Y-m');
        SendMonthlyFinanceReportJob::dispatch($month);

        return response()->json([
            'message' => "Monthly finance report job queued for {$month}.",
            'month' => $month,
        ]);
    }

    private function filteredLedgerQuery(Request $request): Builder
    {
        $query = CallTransaction::query();

        if ($orgId = $request->integer('organization_id')) {
            $query->where('organization_id', $orgId);
        }

        if ($agentId = $request->integer('agent_id')) {
            $query->where('agent_id', $agentId);
        }

        if ($dateFrom = $request->string('date_from')->toString()) {
            $query->whereDate('created_at', '>=', $dateFrom);
        }

        if ($dateTo = $request->string('date_to')->toString()) {
            $query->whereDate('created_at', '<=', $dateTo);
        }

        $profitStatus = $request->string('profit_status')->toString();
        if ($profitStatus === 'profit') {
            $query->whereRaw('revenue > cost');
        } elseif ($profitStatus === 'loss') {
            $query->whereRaw('revenue < cost');
        }

        return $query;
    }
}
