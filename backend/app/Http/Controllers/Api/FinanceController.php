<?php

namespace App\Http\Controllers\Api;

use App\DTOs\FinanceFilterDTO;
use App\Http\Controllers\Controller;
use App\Jobs\SendMonthlyFinanceReportJob;
use App\Services\FinanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceController extends Controller
{
    public function __construct(
        private readonly FinanceService $financeService
    ) {
    }

    public function ledger(Request $request): JsonResponse
    {
        $filter = FinanceFilterDTO::fromRequest($request);

        return response()->json($this->financeService->getLedger($filter));
    }

    public function exportLedger(Request $request): StreamedResponse
    {
        $filter = FinanceFilterDTO::fromRequest($request);

        return response()->streamDownload(
            fn () => $this->financeService->streamLedgerCsv($filter),
            'finance-ledger.csv',
            ['Content-Type' => 'text/csv']
        );
    }

    public function orgSummary(Request $request): JsonResponse
    {
        $filter = FinanceFilterDTO::fromRequest($request);

        return response()->json([
            'organizations' => $this->financeService->getOrganizationSummary($filter),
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
}
