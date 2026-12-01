<?php

namespace App\Contracts\Repositories;

use App\DTOs\CreateCampaignDTO;
use App\Models\Campaign;

interface CampaignRepositoryInterface
{
    public function agentHasActiveCampaign(int $agentId, ?int $excludeCampaignId = null): bool;

    public function findConflictingActivePhones(int $organizationId, array $phones): array;

    public function createWithContacts(CreateCampaignDTO $dto): Campaign;
}
