<?php

namespace App\Services;

use App\Contracts\Repositories\CampaignRepositoryInterface;
use App\DTOs\CampaignContactDTO;
use App\DTOs\CreateCampaignDTO;
use App\Enums\CampaignStatus;
use App\Enums\ContactStatus;
use App\Events\DomainAuditEvent;
use App\Jobs\ProcessCampaignJob;
use App\Models\Agent;
use App\Models\Campaign;
use App\Models\CampaignContact;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CampaignService
{
    private const E164_REGEX = '/^\+[1-9]\d{6,14}$/';

    public function __construct(
        private readonly CampaignRepositoryInterface $campaignRepository
    ) {
    }

    public function launch(int $organizationId, int $agentId, string $name, string $outboundNumber, array $rawContacts): array
    {
        $agent = Agent::where('id', $agentId)
            ->where('organization_id', $organizationId)
            ->first();

        if (! $agent) {
            throw ValidationException::withMessages([
                'agent_id' => ['Selected agent does not belong to the specified organization.'],
            ]);
        }

        if ($this->campaignRepository->agentHasActiveCampaign($agent->id)) {
            throw ValidationException::withMessages([
                'agent_id' => ['This agent already has an active (running or paused) campaign.'],
            ]);
        }

        if (empty($rawContacts)) {
            throw ValidationException::withMessages([
                'contacts' => ['Please provide at least one contact via CSV file or contacts array.'],
            ]);
        }

        $maxCap = (int) config('callforce.max_campaign_contacts', 500);
        if (count($rawContacts) > $maxCap) {
            throw ValidationException::withMessages([
                'contacts' => ["Contact list exceeds maximum allowed size of {$maxCap} contacts."],
            ]);
        }

        [$dedupedContacts, $invalidRows, $duplicatesRemoved] = $this->validateAndDeduplicate($rawContacts);

        if (! empty($invalidRows)) {
            return [
                'error' => true,
                'payload' => [
                    'message' => 'One or more contacts have invalid E.164 phone numbers.',
                    'invalid_rows' => $invalidRows,
                ],
            ];
        }

        $phones = array_map(fn (CampaignContactDTO $c) => $c->phone, $dedupedContacts);
        $conflictingPhones = $this->campaignRepository->findConflictingActivePhones($organizationId, $phones);

        if (! empty($conflictingPhones)) {
            return [
                'error' => true,
                'payload' => [
                    'message' => 'Some phone numbers are already active in another campaign for this organization.',
                    'conflicting_phones' => $conflictingPhones,
                ],
            ];
        }

        $dto = new CreateCampaignDTO(
            organizationId: $organizationId,
            agentId: $agentId,
            name: $name,
            outboundNumber: $outboundNumber,
            contacts: $dedupedContacts,
            duplicatesRemoved: $duplicatesRemoved,
        );

        $campaign = $this->campaignRepository->createWithContacts($dto);

        DomainAuditEvent::dispatch('campaign.created', $campaign, null, [
            'name' => $campaign->name,
            'total_contacts' => $campaign->total_contacts,
            'duplicates_removed' => $duplicatesRemoved,
        ]);

        ProcessCampaignJob::dispatch($campaign->id);

        return [
            'error' => false,
            'campaign' => $campaign->load(['organization:id,name,slug', 'agent:id,name']),
            'duplicates_removed' => $duplicatesRemoved,
        ];
    }

    public function pause(Campaign $campaign): Campaign
    {
        $current = CampaignStatus::from($campaign->status);
        if (! $current->canTransitionTo(CampaignStatus::PAUSED)) {
            throw new \DomainException('Only running campaigns can be paused.');
        }

        $campaign->update(['status' => CampaignStatus::PAUSED->value]);
        DomainAuditEvent::dispatch('campaign.paused', $campaign, ['status' => $current->value], ['status' => CampaignStatus::PAUSED->value]);

        return $campaign;
    }

    public function resume(Campaign $campaign): Campaign
    {
        $current = CampaignStatus::from($campaign->status);
        if ($current !== CampaignStatus::PAUSED) {
            throw new \DomainException('Only paused campaigns can be resumed.');
        }

        if ($this->campaignRepository->agentHasActiveCampaign($campaign->agent_id, $campaign->id)) {
            throw new \DomainException('Agent already has another active campaign.');
        }

        $campaign->update(['status' => CampaignStatus::RUNNING->value]);
        DomainAuditEvent::dispatch('campaign.resumed', $campaign, ['status' => $current->value], ['status' => CampaignStatus::RUNNING->value]);

        ProcessCampaignJob::dispatch($campaign->id);

        return $campaign;
    }

    public function stop(Campaign $campaign): Campaign
    {
        $current = CampaignStatus::from($campaign->status);
        if (! $current->canTransitionTo(CampaignStatus::STOPPED)) {
            throw new \DomainException('Only running or paused campaigns can be stopped.');
        }

        DB::transaction(function () use ($campaign) {
            $campaign->update([
                'status' => CampaignStatus::STOPPED->value,
                'completed_at' => now(),
            ]);

            CampaignContact::where('campaign_id', $campaign->id)
                ->where('status', ContactStatus::PENDING->value)
                ->update(['status' => ContactStatus::CANCELLED->value]);
        });

        DomainAuditEvent::dispatch('campaign.stopped', $campaign, ['status' => $current->value], ['status' => CampaignStatus::STOPPED->value]);

        return $campaign->fresh();
    }

    private function validateAndDeduplicate(array $rawContacts): array
    {
        $invalidRows = [];
        $seenPhones = [];
        $deduped = [];
        $duplicatesRemoved = 0;

        foreach ($rawContacts as $idx => $row) {
            $phone = trim((string) ($row['phone'] ?? ''));
            if (! preg_match(self::E164_REGEX, $phone)) {
                $invalidRows[] = [
                    'row' => $idx + 1,
                    'phone' => $phone,
                    'reason' => 'Invalid E.164 phone number format (expected +1234567890).',
                ];
                continue;
            }

            if (isset($seenPhones[$phone])) {
                $duplicatesRemoved++;
                continue;
            }
            $seenPhones[$phone] = true;

            $customFields = $row['custom_fields'] ?? [];
            if (! is_array($customFields)) {
                $customFields = [];
            }
            foreach ($row as $k => $v) {
                if (! in_array($k, ['phone', 'name', 'context', 'custom_fields'], true)) {
                    $customFields[$k] = $v;
                }
            }

            $deduped[] = new CampaignContactDTO(
                phone: $phone,
                name: isset($row['name']) ? trim((string) $row['name']) : null,
                context: isset($row['context']) ? trim((string) $row['context']) : null,
                customFields: ! empty($customFields) ? $customFields : null,
            );
        }

        return [$deduped, $invalidRows, $duplicatesRemoved];
    }
}
