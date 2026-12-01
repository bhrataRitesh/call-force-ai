<?php

namespace App\Contracts\Repositories;

use App\DTOs\FinanceFilterDTO;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface FinanceRepositoryInterface
{
    public function getDashboardAggregates(bool $includeFinancials): array;

    public function getMonthlyRevenueVsCost(int $months = 12): Collection;

    public function getLedgerSummary(FinanceFilterDTO $filter): array;

    public function getPaginatedLedger(FinanceFilterDTO $filter): LengthAwarePaginator;

    public function chunkLedgerForExport(FinanceFilterDTO $filter, callable $callback): void;

    public function getOrganizationSummary(FinanceFilterDTO $filter): Collection;
}
