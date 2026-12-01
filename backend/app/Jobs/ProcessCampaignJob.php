<?php

namespace App\Jobs;

use App\Models\Campaign;
use App\Models\CampaignContact;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class ProcessCampaignJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $campaignId)
    {
    }

    public function handle(): void
    {
        $campaign = Campaign::with('organization')->find($this->campaignId);

        if (! $campaign || $campaign->status !== 'running') {
            return;
        }

        $org = $campaign->organization;
        $maxConcurrent = max(1, (int) ($org->max_concurrent_calls ?? 5));

        $contactIdsToDispatch = DB::transaction(function () use ($campaign, $org, $maxConcurrent) {
            $activeCount = CampaignContact::where('organization_id', $org->id)
                ->whereIn('status', ['dialing', 'in_progress'])
                ->count();

            $slots = max(0, $maxConcurrent - $activeCount);
            if ($slots === 0) {
                return [];
            }

            $contacts = CampaignContact::where('campaign_id', $campaign->id)
                ->where('status', 'pending')
                ->orderBy('id')
                ->limit($slots)
                ->lockForUpdate()
                ->get();

            if ($contacts->isEmpty()) {
                return [];
            }

            $ids = $contacts->pluck('id')->all();
            CampaignContact::whereIn('id', $ids)->update([
                'status' => 'dialing',
                'last_attempted_at' => now(),
            ]);

            return $ids;
        });

        foreach ($contactIdsToDispatch as $contactId) {
            DialCampaignContactJob::dispatch($contactId);
        }

        if (empty($contactIdsToDispatch)) {
            $remaining = CampaignContact::where('campaign_id', $campaign->id)
                ->whereIn('status', ['pending', 'dialing', 'in_progress'])
                ->count();

            if ($remaining === 0) {
                $campaign->update([
                    'status' => 'completed',
                    'completed_at' => now(),
                ]);
            }
        }
    }
}
