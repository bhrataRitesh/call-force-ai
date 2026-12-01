<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\CallTransaction;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FinanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_finance_totals_margin_pct_and_profit_loss_filters_match_exact_math(): void
    {
        $finance = User::create([
            'name' => 'Finance',
            'email' => 'finance@test.local',
            'password' => Hash::make('secret123'),
            'role' => User::ROLE_FINANCE,
        ]);

        $profitOrg = Organization::create([
            'name' => 'Profit Org',
            'slug' => 'profit-org',
            'email' => 'p@test.local',
            'status' => 'active',
        ]);

        $lossOrg = Organization::create([
            'name' => 'Loss Org',
            'slug' => 'loss-org',
            'email' => 'l@test.local',
            'status' => 'active',
        ]);

        $profitAgent = Agent::create([
            'organization_id' => $profitOrg->id,
            'name' => 'P Agent',
            'phone_number' => '+14155550101',
            'voice' => 'alloy',
            'languages' => ['en-US'],
            'direction' => 'outbound',
            'call_type' => 'sip',
            'status' => 'active',
        ]);

        $lossAgent = Agent::create([
            'organization_id' => $lossOrg->id,
            'name' => 'L Agent',
            'phone_number' => '+14155550102',
            'voice' => 'alloy',
            'languages' => ['en-US'],
            'direction' => 'outbound',
            'call_type' => 'sip',
            'status' => 'active',
        ]);

        // Profit Org: revenue 100, cost 40 -> profit 60, margin 60%
        CallTransaction::create([
            'organization_id' => $profitOrg->id,
            'agent_id' => $profitAgent->id,
            'direction' => 'outbound',
            'call_type' => 'sip',
            'duration_seconds' => 120,
            'cost' => 40.00,
            'revenue' => 100.00,
            'status' => 'ended',
        ]);

        // Loss Org: revenue 20, cost 50 -> profit -30, margin -150%
        CallTransaction::create([
            'organization_id' => $lossOrg->id,
            'agent_id' => $lossAgent->id,
            'direction' => 'outbound',
            'call_type' => 'sip',
            'duration_seconds' => 60,
            'cost' => 50.00,
            'revenue' => 20.00,
            'status' => 'ended',
        ]);

        // Overall ledger: revenue 120, cost 90, profit 30, margin 25%
        $ledger = $this->actingAs($finance)->getJson('/api/finance/ledger')->assertStatus(200);
        $this->assertEquals(120.0, $ledger->json('summary.total_revenue'));
        $this->assertEquals(90.0, $ledger->json('summary.total_cost'));
        $this->assertEquals(30.0, $ledger->json('summary.net_profit'));
        $this->assertEquals(25.0, $ledger->json('summary.margin_pct'));

        // Profit-only org summary
        $profitSummary = $this->actingAs($finance)
            ->getJson('/api/finance/org-summary?profit_status=profit')
            ->assertStatus(200);
        $this->assertCount(1, $profitSummary->json('organizations'));
        $this->assertEquals($profitOrg->id, $profitSummary->json('organizations.0.organization_id'));
        $this->assertEquals(60.0, $profitSummary->json('organizations.0.margin_pct'));

        // Loss-only org summary
        $lossSummary = $this->actingAs($finance)
            ->getJson('/api/finance/org-summary?profit_status=loss')
            ->assertStatus(200);
        $this->assertCount(1, $lossSummary->json('organizations'));
        $this->assertEquals($lossOrg->id, $lossSummary->json('organizations.0.organization_id'));
        $this->assertEquals(-30.0, $lossSummary->json('organizations.0.profit'));
    }
}
