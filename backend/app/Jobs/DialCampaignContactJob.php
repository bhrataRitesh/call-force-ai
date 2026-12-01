<?php

namespace App\Jobs;

use App\Models\CallTransaction;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Organization;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class DialCampaignContactJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $contactId)
    {
    }

    public function handle(): void
    {
        $contact = CampaignContact::with('campaign.agent')->find($this->contactId);

        if (! $contact || ! $contact->campaign) {
            return;
        }

        $campaign = $contact->campaign;

        if ($campaign->status === 'paused') {
            $contact->update(['status' => 'pending']);
            return;
        }

        if ($campaign->status === 'stopped') {
            $contact->update(['status' => 'cancelled']);
            return;
        }

        if ($campaign->status !== 'running') {
            return;
        }

        $roll = random_int(1, 100);
        if ($roll <= 60) {
            $outcome = 'ended';
            $duration = random_int(30, 240);
        } elseif ($roll <= 80) {
            $outcome = 'unanswered';
            $duration = 0;
        } elseif ($roll <= 92) {
            $outcome = 'declined';
            $duration = random_int(2, 10);
        } else {
            $outcome = 'failed';
            $duration = 0;
        }

        $minutes = $duration / 60;
        $cost = $outcome === 'ended' ? round(max(0.01, $minutes * 0.018), 4) : 0.0050;
        $revenue = $outcome === 'ended' ? round(max(0.02, $minutes * 0.055), 4) : 0.0000;

        DB::transaction(function () use ($contact, $campaign, $outcome, $duration, $cost, $revenue) {
            $contact->update([
                'status' => $outcome,
                'attempts' => $contact->attempts + 1,
                'duration_seconds' => $duration,
                'last_attempted_at' => now(),
            ]);

            CallTransaction::create([
                'organization_id' => $campaign->organization_id,
                'agent_id' => $campaign->agent_id,
                'campaign_id' => $campaign->id,
                'direction' => 'outbound',
                'call_type' => $campaign->agent?->call_type ?? 'sip',
                'from_number' => $campaign->outbound_number,
                'to_number' => $contact->phone,
                'duration_seconds' => $duration,
                'cost' => $cost,
                'revenue' => $revenue,
                'status' => $outcome,
            ]);

            if ($revenue > 0) {
                $org = Organization::whereKey($campaign->organization_id)->lockForUpdate()->first();
                if ($org) {
                    $org->wallet_balance = max(0, round((float) $org->wallet_balance - $revenue, 4));
                    $org->save();
                }
            }
        });

        // Trigger next batch if campaign is still running
        $freshCampaign = Campaign::find($campaign->id);
        if ($freshCampaign && $freshCampaign->status === 'running') {
            ProcessCampaignJob::dispatch($campaign->id);
        }
    }
}
