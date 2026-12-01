<?php

namespace Tests\Feature;

use App\Models\CreditPackage;
use App\Models\Organization;
use App\Models\PackagePurchase;
use App\Models\PaymentGatewaySetting;
use App\Models\ProcessedWebhookEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RazorpayWebhookIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_razorpay_keys_are_masked_in_api_responses(): void
    {
        $admin = User::create([
            'name' => 'Super',
            'email' => 'super@test.local',
            'password' => Hash::make('secret123'),
            'role' => User::ROLE_SUPER_ADMIN,
        ]);

        $this->actingAs($admin)->putJson('/api/payments/settings', [
            'publishable_key' => 'rzp_test_1234567890abcdef',
            'secret_key' => 'rzp_secret_9876543210zyxwvu',
            'webhook_secret' => 'whsec_test_secret_1234',
            'is_test_mode' => true,
        ])->assertStatus(200);

        $res = $this->actingAs($admin)->getJson('/api/payments/settings')->assertStatus(200);

        $res->assertJsonMissing(['secret_key' => 'rzp_secret_9876543210zyxwvu']);
        $this->assertStringContainsString('••••', $res->json('settings.secret_key_masked'));
        $this->assertStringEndsWith('xwvu', $res->json('settings.secret_key_masked'));
    }

    public function test_duplicate_razorpay_payment_link_paid_webhook_credits_wallet_only_once(): void
    {
        $webhookSecret = 'whsec_razorpay_idempotency_secret';

        $setting = new PaymentGatewaySetting(['provider' => 'razorpay', 'is_test_mode' => true]);
        $setting->setEncryptedKeys('rzp_test_123', 'rzp_secret_123', $webhookSecret);
        $setting->save();

        $org = Organization::create([
            'name' => 'Acme Voice',
            'slug' => 'acme-voice',
            'email' => 'acme@test.local',
            'status' => 'active',
            'wallet_balance' => 100.00,
        ]);

        $package = CreditPackage::create([
            'name' => 'Growth Pack',
            'price_cents' => 19900,
            'credits_given' => 2500.00,
            'status' => 'active',
        ]);

        $purchase = PackagePurchase::create([
            'organization_id' => $org->id,
            'credit_package_id' => $package->id,
            'amount_cents' => 19900,
            'credits_added' => 2500.00,
            'stripe_session_id' => 'plink_test_unique_1',
            'status' => 'pending',
        ]);

        $payload = json_encode([
            'event' => 'payment_link.paid',
            'event_id' => 'evt_rzp_idempotent_001',
            'payload' => [
                'payment_link' => [
                    'entity' => [
                        'id' => 'plink_test_unique_1',
                        'notes' => [
                            'organization_id' => (string) $org->id,
                            'package_id' => (string) $package->id,
                            'purchase_id' => (string) $purchase->id,
                        ],
                    ],
                ],
                'payment' => [
                    'entity' => [
                        'id' => 'pay_test_12345',
                    ],
                ],
            ],
        ]);

        $signature = hash_hmac('sha256', $payload, $webhookSecret);

        // Invalid signature must fail
        $this->call('POST', '/api/webhooks/razorpay', [], [], [], [
            'HTTP_X_RAZORPAY_SIGNATURE' => 'invalid_sig',
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertStatus(400);

        // First valid delivery
        $first = $this->call('POST', '/api/webhooks/razorpay', [], [], [], [
            'HTTP_X_RAZORPAY_SIGNATURE' => $signature,
            'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_rzp_idempotent_001',
            'CONTENT_TYPE' => 'application/json',
        ], $payload);
        $first->assertStatus(200)->assertJson(['status' => 'processed']);

        $org->refresh();
        $this->assertEquals(2600.00, (float) $org->wallet_balance);

        // Second delivery of the exact same event
        $second = $this->call('POST', '/api/webhooks/razorpay', [], [], [], [
            'HTTP_X_RAZORPAY_SIGNATURE' => $signature,
            'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_rzp_idempotent_001',
            'CONTENT_TYPE' => 'application/json',
        ], $payload);
        $second->assertStatus(200)->assertJson(['status' => 'already_processed']);

        $org->refresh();
        $this->assertEquals(2600.00, (float) $org->wallet_balance);
        $this->assertEquals(1, ProcessedWebhookEvent::where('stripe_event_id', 'evt_rzp_idempotent_001')->count());
    }
}
