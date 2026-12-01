<?php

namespace App\DTOs;

readonly class CampaignContactDTO
{
    public function __construct(
        public string $phone,
        public ?string $name = null,
        public ?string $context = null,
        public ?array $customFields = null,
    ) {
    }
}
