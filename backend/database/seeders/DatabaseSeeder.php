<?php

namespace Database\Seeders;

use App\Models\Agent;
use App\Models\CallTransaction;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\CreditPackage;
use App\Models\Organization;
use App\Models\PackagePurchase;
use App\Models\PaymentGatewaySetting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $password = Hash::make('Password123!');

        $superAdmin = User::updateOrCreate(
            ['email' => 'superadmin@callforce.local'],
            [
                'name' => 'Alex Mercer (Super Admin)',
                'password' => $password,
                'role' => User::ROLE_SUPER_ADMIN,
                'two_factor_enabled' => false,
            ]
        );

        User::updateOrCreate(
            ['email' => 'finance@callforce.local'],
            [
                'name' => 'Priya Nair (Finance)',
                'password' => $password,
                'role' => User::ROLE_FINANCE,
                'two_factor_enabled' => false,
            ]
        );

        User::updateOrCreate(
            ['email' => 'support@callforce.local'],
            [
                'name' => 'Jordan Lee (Support)',
                'password' => $password,
                'role' => User::ROLE_SUPPORT,
                'two_factor_enabled' => false,
            ]
        );

        $gateway = PaymentGatewaySetting::firstOrNew(['provider' => 'razorpay']);
        if (! $gateway->exists) {
            $gateway->setEncryptedKeys(
                'rzp_test_demo_callforce_1234',
                'rzp_secret_demo_callforce_5678',
                'whsec_demo_callforce_test_9012'
            );
            $gateway->is_test_mode = true;
            $gateway->updated_by = $superAdmin->id;
            $gateway->save();
        }

        if (Organization::count() >= 50) {
            return;
        }

        $now = now();

        // 1. Seed 55 Organizations
        $orgRows = [];
        $companyPrefixes = ['Apex', 'Northstar', 'Vanguard', 'Vertex', 'Clearview', 'Summit', 'Harbor', 'Keystone', 'Meridian', 'Beacon', 'Crestline'];
        $companySuffixes = ['Health', 'Logistics', 'Financial', 'Motors', 'Realty', 'Retail', 'Insurance', 'Telecom', 'Services', 'Labs'];

        for ($i = 1; $i <= 55; $i++) {
            $name = $companyPrefixes[($i - 1) % count($companyPrefixes)] . ' ' . $companySuffixes[($i * 3) % count($companySuffixes)] . " #{$i}";
            $orgRows[] = [
                'name' => $name,
                'slug' => Str::slug($name),
                'email' => "ops{$i}@example-org.local",
                'status' => $i <= 44 ? 'active' : 'inactive',
                'wallet_balance' => round(mt_rand(5000, 250000) / 100, 4),
                'has_sms' => $i % 2 === 0,
                'has_call_transfer' => $i % 3 !== 0,
                'has_caller_memory' => $i % 4 === 0,
                'max_concurrent_calls' => ($i % 5) + 3,
                'created_at' => $now->copy()->subDays(mt_rand(1, 320)),
                'updated_at' => $now,
            ];
        }
        Organization::insert($orgRows);
        $orgIds = Organization::orderBy('id')->pluck('id')->all();

        // 2. Seed 220 Agents (4 per org)
        $voices = ['alloy', 'echo', 'fable', 'onyx', 'nova', 'shimmer'];
        $langSets = [
            json_encode(['en-US']),
            json_encode(['en-US', 'es-ES']),
            json_encode(['en-GB', 'fr-FR']),
            json_encode(['en-US', 'hi-IN']),
        ];

        $agentRows = [];
        $agentSeq = 1;
        foreach ($orgIds as $orgId) {
            for ($j = 1; $j <= 4; $j++) {
                $direction = $j % 2 === 0 ? 'outbound' : 'inbound';
                $callType = $j % 3 === 0 ? 'web' : 'sip';
                $agentRows[] = [
                    'organization_id' => $orgId,
                    'name' => "Agent {$agentSeq} (" . ucfirst($direction) . ')',
                    'phone_number' => '+1415555' . str_pad((string) $agentSeq, 4, '0', STR_PAD_LEFT),
                    'voice' => $voices[$agentSeq % count($voices)],
                    'languages' => $langSets[$agentSeq % count($langSets)],
                    'direction' => $direction,
                    'call_type' => $callType,
                    'status' => ($agentSeq % 10 === 0) ? 'inactive' : 'active',
                    'call_transfer_settings' => json_encode([
                        'enabled' => $j % 2 === 0,
                        'transfer_number' => $j % 2 === 0 ? '+14155559999' : null,
                        'condition' => $j % 2 === 0 ? 'User requests human supervisor' : null,
                    ]),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $agentSeq++;
            }
        }
        foreach (array_chunk($agentRows, 100) as $chunk) {
            Agent::insert($chunk);
        }

        $agentsByOrg = Agent::select('id', 'organization_id', 'direction', 'call_type', 'phone_number')
            ->get()
            ->groupBy('organization_id');

        // 3. Seed 4 Credit Packages & 30 Purchases
        $packages = [
            ['name' => 'Starter Pack', 'price_cents' => 4900, 'credits_given' => 500, 'status' => 'active', 'description' => 'Ideal for pilot voice campaigns and small support desks.'],
            ['name' => 'Growth Pack', 'price_cents' => 19900, 'credits_given' => 2500, 'status' => 'active', 'description' => 'Best value for growing outbound & inbound teams.'],
            ['name' => 'Scale Pack', 'price_cents' => 49900, 'credits_given' => 7500, 'status' => 'active', 'description' => 'High-volume concurrent calling credits with priority routing.'],
            ['name' => 'Enterprise Legacy', 'price_cents' => 149900, 'credits_given' => 25000, 'status' => 'inactive', 'description' => 'Archived annual enterprise tier.'],
        ];
        foreach ($packages as $pkg) {
            CreditPackage::create($pkg);
        }
        $packageModels = CreditPackage::all();

        $purchaseRows = [];
        for ($p = 1; $p <= 30; $p++) {
            $pkg = $packageModels[$p % 3];
            $orgId = $orgIds[($p * 2) % count($orgIds)];
            $createdAt = $now->copy()->subDays(mt_rand(1, 180));
            $purchaseRows[] = [
                'organization_id' => $orgId,
                'credit_package_id' => $pkg->id,
                'amount_cents' => $pkg->price_cents,
                'credits_added' => $pkg->credits_given,
                'stripe_session_id' => 'cs_test_seed_' . Str::random(24),
                'stripe_payment_intent_id' => 'pi_test_seed_' . Str::random(20),
                'status' => 'completed',
                'completed_at' => $createdAt,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ];
        }
        PackagePurchase::insert($purchaseRows);

        // 4. Seed 4 Campaigns with Contacts
        $campaignStatuses = ['completed', 'paused', 'running', 'stopped'];
        foreach ($campaignStatuses as $idx => $cStatus) {
            $orgId = $orgIds[$idx];
            $agent = $agentsByOrg[$orgId]->first();
            $campaign = Campaign::create([
                'organization_id' => $orgId,
                'agent_id' => $agent->id,
                'name' => 'Q4 Outreach Wave ' . ($idx + 1),
                'outbound_number' => $agent->phone_number,
                'status' => $cStatus,
                'total_contacts' => 25,
                'started_at' => $now->copy()->subHours(12 - $idx),
                'completed_at' => in_array($cStatus, ['completed', 'stopped'], true) ? $now->copy()->subHours(2) : null,
            ]);

            $contactRows = [];
            for ($c = 1; $c <= 25; $c++) {
                $contactStatus = match ($cStatus) {
                    'completed' => ($c % 4 === 0 ? 'unanswered' : 'ended'),
                    'stopped' => ($c <= 10 ? 'ended' : 'cancelled'),
                    'paused' => ($c <= 8 ? 'ended' : 'pending'),
                    'running' => ($c <= 6 ? 'ended' : 'pending'),
                };
                $contactRows[] = [
                    'campaign_id' => $campaign->id,
                    'organization_id' => $orgId,
                    'phone' => '+1202555' . str_pad((string) (($idx * 100) + $c), 4, '0', STR_PAD_LEFT),
                    'name' => "Lead {$idx}-{$c}",
                    'context' => 'Follow-up on demo request',
                    'custom_fields' => json_encode(['tier' => $c % 2 === 0 ? 'pro' : 'starter']),
                    'status' => $contactStatus,
                    'attempts' => $contactStatus === 'pending' || $contactStatus === 'cancelled' ? 0 : 1,
                    'duration_seconds' => $contactStatus === 'ended' ? mt_rand(35, 190) : 0,
                    'last_attempted_at' => $contactStatus === 'ended' ? $now->copy()->subMinutes(mt_rand(10, 300)) : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            CampaignContact::insert($contactRows);
        }

        // 5. Seed 20,500 Call Transactions across past 12 months (chunked for speed)
        $allAgents = Agent::select('id', 'organization_id', 'direction', 'call_type', 'phone_number')->get()->all();
        $agentCount = count($allAgents);
        $outcomes = ['ended', 'ended', 'ended', 'ended', 'unanswered', 'declined', 'failed'];

        DB::disableQueryLog();
        $batch = [];
        for ($t = 1; $t <= 20500; $t++) {
            $ag = $allAgents[$t % $agentCount];
            $outcome = $outcomes[$t % count($outcomes)];
            $duration = $outcome === 'ended' ? mt_rand(25, 320) : ($outcome === 'declined' ? mt_rand(2, 10) : 0);

            // Make ~15% of orgs/calls loss-making for realistic profit/loss filtering
            $isLossOrg = ($ag->organization_id % 7 === 0);
            if ($outcome === 'ended') {
                $minutes = $duration / 60;
                $cost = round($minutes * ($isLossOrg ? 0.065 : 0.018), 4);
                $revenue = round($minutes * ($isLossOrg ? 0.032 : 0.058), 4);
            } else {
                $cost = 0.0080;
                $revenue = 0.0000;
            }

            $ts = $now->copy()->subDays(mt_rand(0, 355))->subMinutes(mt_rand(0, 1440))->toDateTimeString();

            $batch[] = [
                'organization_id' => $ag->organization_id,
                'agent_id' => $ag->id,
                'campaign_id' => null,
                'direction' => $ag->direction,
                'call_type' => $ag->call_type,
                'from_number' => $ag->phone_number,
                'to_number' => '+1310555' . str_pad((string) ($t % 9999), 4, '0', STR_PAD_LEFT),
                'duration_seconds' => $duration,
                'cost' => $cost,
                'revenue' => $revenue,
                'status' => $outcome,
                'created_at' => $ts,
                'updated_at' => $ts,
            ];

            if (count($batch) === 500) {
                CallTransaction::insert($batch);
                $batch = [];
            }
        }
        if (! empty($batch)) {
            CallTransaction::insert($batch);
        }
    }
}
