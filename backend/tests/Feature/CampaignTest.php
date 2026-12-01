<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CampaignTest extends TestCase
{
    use RefreshDatabase;

    public function test_campaign_validation_guards_and_pause_resume_stop_transitions(): void
    {
        Queue::fake();

        $admin = User::create([
            'name' => 'Super',
            'email' => 'super@test.local',
            'password' => Hash::make('secret123'),
            'role' => User::ROLE_SUPER_ADMIN,
        ]);

        $org = Organization::create([
            'name' => 'Dialer Org',
            'slug' => 'dialer-org',
            'email' => 'dialer@test.local',
            'status' => 'active',
            'wallet_balance' => 500,
        ]);

        $agent1 = Agent::create([
            'organization_id' => $org->id,
            'name' => 'Agent One',
            'phone_number' => '+14155550001',
            'voice' => 'alloy',
            'languages' => ['en-US'],
            'direction' => 'outbound',
            'call_type' => 'sip',
            'status' => 'active',
        ]);

        $agent2 = Agent::create([
            'organization_id' => $org->id,
            'name' => 'Agent Two',
            'phone_number' => '+14155550002',
            'voice' => 'nova',
            'languages' => ['en-US'],
            'direction' => 'outbound',
            'call_type' => 'sip',
            'status' => 'active',
        ]);

        // 1. Invalid E.164 rejected
        $this->actingAs($admin)->postJson('/api/campaigns', [
            'organization_id' => $org->id,
            'agent_id' => $agent1->id,
            'name' => 'Bad Numbers',
            'outbound_number' => '+14155550001',
            'contacts' => [
                ['phone' => '12345', 'name' => 'Invalid'],
            ],
        ])->assertStatus(422)->assertJsonStructure(['invalid_rows']);

        // 2. Valid campaign with duplicate number in same upload gets deduped
        $createRes = $this->actingAs($admin)->postJson('/api/campaigns', [
            'organization_id' => $org->id,
            'agent_id' => $agent1->id,
            'name' => 'Wave 1',
            'outbound_number' => '+14155550001',
            'contacts' => [
                ['phone' => '+12025550111', 'name' => 'Alice'],
                ['phone' => '+12025550111', 'name' => 'Alice Dup'],
                ['phone' => '+12025550222', 'name' => 'Bob'],
            ],
        ])->assertStatus(201);

        $createRes->assertJson(['duplicates_removed' => 1]);
        $campaignId = $createRes->json('campaign.id');
        $this->assertEquals(2, Campaign::find($campaignId)->total_contacts);

        // 3. One active campaign per agent guard
        $this->actingAs($admin)->postJson('/api/campaigns', [
            'organization_id' => $org->id,
            'agent_id' => $agent1->id,
            'name' => 'Wave 2 Same Agent',
            'outbound_number' => '+14155550001',
            'contacts' => [
                ['phone' => '+12025550333', 'name' => 'Charlie'],
            ],
        ])->assertStatus(422);

        // 4. Cross-campaign number conflict guard for same org (different agent)
        $this->actingAs($admin)->postJson('/api/campaigns', [
            'organization_id' => $org->id,
            'agent_id' => $agent2->id,
            'name' => 'Wave 2 Conflicting Phone',
            'outbound_number' => '+14155550002',
            'contacts' => [
                ['phone' => '+12025550111', 'name' => 'Alice Again'],
            ],
        ])->assertStatus(422)->assertJsonStructure(['conflicting_phones']);

        // 5. Pause -> Resume -> Stop cancels pending contacts
        $this->actingAs($admin)->postJson("/api/campaigns/{$campaignId}/pause")
            ->assertStatus(200)
            ->assertJsonPath('campaign.status', 'paused');

        $this->actingAs($admin)->postJson("/api/campaigns/{$campaignId}/resume")
            ->assertStatus(200)
            ->assertJsonPath('campaign.status', 'running');

        $this->actingAs($admin)->postJson("/api/campaigns/{$campaignId}/stop")
            ->assertStatus(200)
            ->assertJsonPath('campaign.status', 'stopped');

        $this->assertEquals(
            2,
            CampaignContact::where('campaign_id', $campaignId)->where('status', 'cancelled')->count()
        );
    }
}
