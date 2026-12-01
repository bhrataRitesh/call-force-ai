<?php

namespace App\DTOs;

use Illuminate\Http\Request;

readonly class FinanceFilterDTO
{
    public function __construct(
        public ?int $organizationId = null,
        public ?int $agentId = null,
        public ?string $dateFrom = null,
        public ?string $dateTo = null,
        public string $profitStatus = 'all',
        public int $perPage = 20,
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return new self(
            organizationId: $request->integer('organization_id') ?: null,
            agentId: $request->integer('agent_id') ?: null,
            dateFrom: $request->string('date_from')->toString() ?: null,
            dateTo: $request->string('date_to')->toString() ?: null,
            profitStatus: $request->string('profit_status')->toString() ?: 'all',
            perPage: min(max($request->integer('per_page', 20), 1), 100),
        );
    }
}
