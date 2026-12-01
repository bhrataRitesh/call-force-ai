<?php

namespace App\Services;

use App\Contracts\Repositories\FinanceRepositoryInterface;
use App\DTOs\FinanceFilterDTO;
use Illuminate\Support\Collection;

class FinanceService
{
    public function __construct(
        private readonly FinanceRepositoryInterface $financeRepository
    ) {
    }

    public function getLedger(FinanceFilterDTO $filter): array
    {
        return [
            'summary' => $this->financeRepository->getLedgerSummary($filter),
            'ledger' => $this->financeRepository->getPaginatedLedger($filter),
        ];
    }

    public function streamLedgerCsv(FinanceFilterDTO $filter): void
    {
        $handle = fopen('php://output', 'w');
        fputcsv($handle, ['ID', 'Organization', 'Agent', 'Direction', 'Call Type', 'Duration (s)', 'Cost', 'Revenue', 'Profit/Loss', 'Status', 'Timestamp']);

        $this->financeRepository->chunkLedgerForExport($filter, function ($rows) use ($handle) {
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
    }

    public function getOrganizationSummary(FinanceFilterDTO $filter): Collection
    {
        return $this->financeRepository->getOrganizationSummary($filter);
    }
}
