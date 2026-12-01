<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CampaignResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'agent_id' => $this->agent_id,
            'name' => $this->name,
            'outbound_number' => $this->outbound_number,
            'status' => $this->status,
            'total_contacts' => $this->total_contacts,
            'started_at' => $this->started_at,
            'completed_at' => $this->completed_at,
            'created_at' => $this->created_at,
            'organization' => $this->whenLoaded('organization'),
            'agent' => $this->whenLoaded('agent'),
        ];
    }
}
