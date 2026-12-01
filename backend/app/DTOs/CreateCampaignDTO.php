<?php

namespace App\DTOs;

readonly class CreateCampaignDTO
{
    /**
     * @param CampaignContactDTO[] $contacts
     */
    public function __construct(
        public int $organizationId,
        public int $agentId,
        public string $name,
        public string $outboundNumber,
        public array $contacts,
        public int $duplicatesRemoved = 0,
    ) {
    }
}
