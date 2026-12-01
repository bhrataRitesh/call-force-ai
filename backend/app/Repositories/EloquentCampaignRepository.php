<?php

namespace App\Repositories;

use App\Contracts\Repositories\CampaignRepositoryInterface;
use App\DTOs\CreateCampaignDTO;
use App\Enums\CampaignStatus;
use App\Enums\ContactStatus;
use App\Models\Campaign;
use App\Models\CampaignContact;
use Illuminate\Support\Facades\DB;

class EloquentCampaignRepository implements CampaignRepositoryInterface
{
    public function agentHasActiveCampaign(int $agentId, ?int $excludeCampaignId = null): bool
    {
        $query = Campaign::where('agent_id', $agentId)
            ->whereIn('status', CampaignStatus::activeValues());

        if ($excludeCampaignId !== null) {
            $query->where('id', '!=', $excludeCampaignId);
        }

        return $query->exists();
    }

    public function findConflictingActivePhones(int $organizationId, array $phones): array
    {
        return CampaignContact::where('organization_id', $organizationId)
            ->whereIn('phone', $phones)
            ->whereIn('status', ContactStatus::activeValues())
            ->whereHas('campaign', fn ($q) => $q->whereIn('status', CampaignStatus::activeValues()))
            ->pluck('phone')
            ->unique()
            ->values()
            ->all();
    }

    public function createWithContacts(CreateCampaignDTO $dto): Campaign
    {
        return DB::transaction(function () use ($dto) {
            $campaign = Campaign::create([
                'organization_id' => $dto->organizationId,
                'agent_id' => $dto->agentId,
                'name' => $dto->name,
                'outbound_number' => $dto->outboundNumber,
                'status' => CampaignStatus::RUNNING->value,
                'total_contacts' => count($dto->contacts),
                'started_at' => now(),
            ]);

            $now = now();
            $insertRows = array_map(fn ($c) => [
                'campaign_id' => $campaign->id,
                'organization_id' => $campaign->organization_id,
                'phone' => $c->phone,
                'name' => $c->name,
                'context' => $c->context,
                'custom_fields' => $c->customFields ? json_encode($c->customFields) : null,
                'status' => ContactStatus::PENDING->value,
                'attempts' => 0,
                'duration_seconds' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ], $dto->contacts);

            foreach (array_chunk($insertRows, 250) as $chunk) {
                CampaignContact::insert($chunk);
            }

            return $campaign;
        });
    }
}
