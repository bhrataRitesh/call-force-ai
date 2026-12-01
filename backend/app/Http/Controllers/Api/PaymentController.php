<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CreditPackage;
use App\Models\Organization;
use App\Models\PackagePurchase;
use App\Models\PaymentGatewaySetting;
use App\Models\ProcessedWebhookEvent;
use App\Services\AuditLogService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Stripe\Exception\SignatureVerificationException;
use Stripe\StripeClient;
use Stripe\Webhook;
use UnexpectedValueException;

class PaymentController extends Controller
{
    public function getSettings(): JsonResponse
    {
        $setting = PaymentGatewaySetting::where('provider', 'stripe')->first();

        return response()->json([
            'settings' => $setting ? $setting->toMaskedArray() : [
                'provider' => 'stripe',
                'publishable_key_masked' => null,
                'secret_key_masked' => null,
                'webhook_secret_masked' => null,
                'has_publishable_key' => false,
                'has_secret_key' => false,
                'has_webhook_secret' => false,
                'is_test_mode' => true,
                'updated_at' => null,
            ],
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'publishable_key' => ['nullable', 'string', 'max:255'],
            'secret_key' => ['nullable', 'string', 'max:255'],
            'webhook_secret' => ['nullable', 'string', 'max:255'],
            'is_test_mode' => ['sometimes', 'boolean'],
        ]);

        $setting = PaymentGatewaySetting::firstOrNew(['provider' => 'stripe']);
        $setting->setEncryptedKeys(
            $data['publishable_key'] ?? null,
            $data['secret_key'] ?? null,
            $data['webhook_secret'] ?? null
        );
        if (array_key_exists('is_test_mode', $data)) {
            $setting->is_test_mode = $data['is_test_mode'];
        }
        $setting->updated_by = $request->user()->id;
        $setting->save();

        AuditLogService::record('payment_gateway.updated', $setting, null, [
            'provider' => 'stripe',
            'is_test_mode' => $setting->is_test_mode,
            'publishable_key_updated' => ! empty($data['publishable_key']),
            'secret_key_updated' => ! empty($data['secret_key']),
            'webhook_secret_updated' => ! empty($data['webhook_secret']),
        ]);

        return response()->json([
            'settings' => $setting->toMaskedArray(),
        ]);
    }

    public function createCheckoutSession(Request $request): JsonResponse
    {
        $data = $request->validate([
            'organization_id' => ['required', 'exists:organizations,id'],
            'credit_package_id' => ['required', 'exists:credit_packages,id'],
        ]);

        $org = Organization::findOrFail($data['organization_id']);
        $package = CreditPackage::where('status', 'active')->findOrFail($data['credit_package_id']);

        $setting = PaymentGatewaySetting::where('provider', 'stripe')->first();
        $secretKey = $setting?->getDecryptedSecretKey();

        if (! $secretKey) {
            return response()->json([
                'message' => 'Stripe secret key is not configured. Please configure Stripe Test Mode keys in Payment Settings.',
            ], 422);
        }

        $purchase = PackagePurchase::create([
            'organization_id' => $org->id,
            'credit_package_id' => $package->id,
            'amount_cents' => $package->price_cents,
            'credits_added' => $package->credits_given,
            'status' => 'pending',
        ]);

        $frontendUrl = rtrim((string) config('callforce.frontend_url'), '/');
        $stripe = new StripeClient($secretKey);

        $session = $stripe->checkout->sessions->create([
            'mode' => 'payment',
            'payment_method_types' => ['card'],
            'line_items' => [[
                'price_data' => [
                    'currency' => 'usd',
                    'product_data' => [
                        'name' => "{$package->name} ({$package->credits_given} Credits)",
                        'description' => $package->description ?? 'Call Force AI Credits',
                    ],
                    'unit_amount' => $package->price_cents,
                ],
                'quantity' => 1,
            ]],
            'metadata' => [
                'organization_id' => (string) $org->id,
                'package_id' => (string) $package->id,
                'purchase_id' => (string) $purchase->id,
            ],
            'success_url' => "{$frontendUrl}/organizations/{$org->id}?checkout=success&session_id={CHECKOUT_SESSION_ID}",
            'cancel_url' => "{$frontendUrl}/organizations/{$org->id}?checkout=cancelled",
        ]);

        $purchase->update(['stripe_session_id' => $session->id]);

        AuditLogService::record('payment.checkout_initiated', $purchase, null, [
            'organization_id' => $org->id,
            'package_id' => $package->id,
            'stripe_session_id' => $session->id,
        ]);

        return response()->json([
            'checkout_url' => $session->url,
            'session_id' => $session->id,
            'purchase_id' => $purchase->id,
        ]);
    }

    public function handleWebhook(Request $request): JsonResponse
    {
        $payload = $request->getContent();
        $sigHeader = (string) $request->header('Stripe-Signature', '');

        $setting = PaymentGatewaySetting::where('provider', 'stripe')->first();
        $webhookSecret = $setting?->getDecryptedWebhookSecret() ?? config('services.stripe.webhook_secret');

        if (! $webhookSecret) {
            return response()->json(['message' => 'Webhook secret not configured.'], 400);
        }

        try {
            $event = Webhook::constructEvent($payload, $sigHeader, $webhookSecret);
        } catch (UnexpectedValueException|SignatureVerificationException $e) {
            return response()->json(['message' => 'Invalid Stripe webhook signature.'], 400);
        }

        $result = DB::transaction(function () use ($event, $payload) {
            if (ProcessedWebhookEvent::where('stripe_event_id', $event->id)->exists()) {
                return 'already_processed';
            }

            try {
                ProcessedWebhookEvent::create([
                    'stripe_event_id' => $event->id,
                    'event_type' => $event->type,
                    'payload_hash' => hash('sha256', $payload),
                    'processed_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                return 'already_processed';
            }

            if ($event->type === 'checkout.session.completed') {
                $session = $event->data->object;
                $metadata = $session->metadata ?? null;
                $orgId = (int) ($metadata->organization_id ?? 0);
                $purchaseId = (int) ($metadata->purchase_id ?? 0);

                if ($orgId > 0) {
                    $org = Organization::whereKey($orgId)->lockForUpdate()->first();
                    if (! $org) {
                        return 'org_not_found';
                    }

                    $purchase = $purchaseId > 0
                        ? PackagePurchase::whereKey($purchaseId)->lockForUpdate()->first()
                        : PackagePurchase::where('stripe_session_id', $session->id)->lockForUpdate()->first();

                    $creditsToAdd = 0.0;
                    if ($purchase && $purchase->status !== 'completed') {
                        $creditsToAdd = (float) $purchase->credits_added;
                        $purchase->update([
                            'status' => 'completed',
                            'stripe_payment_intent_id' => $session->payment_intent ?? null,
                            'completed_at' => now(),
                        ]);
                    } elseif (! $purchase && isset($metadata->package_id)) {
                        $pkg = CreditPackage::find((int) $metadata->package_id);
                        if ($pkg) {
                            $creditsToAdd = (float) $pkg->credits_given;
                            $purchase = PackagePurchase::create([
                                'organization_id' => $org->id,
                                'credit_package_id' => $pkg->id,
                                'amount_cents' => $pkg->price_cents,
                                'credits_added' => $pkg->credits_given,
                                'stripe_session_id' => $session->id ?? null,
                                'stripe_payment_intent_id' => $session->payment_intent ?? null,
                                'status' => 'completed',
                                'completed_at' => now(),
                            ]);
                        }
                    }

                    if ($creditsToAdd > 0) {
                        $oldBalance = (float) $org->wallet_balance;
                        $org->wallet_balance = round($oldBalance + $creditsToAdd, 4);
                        $org->save();

                        AuditLogService::record('wallet.credited_stripe', $org, [
                            'wallet_balance' => $oldBalance,
                        ], [
                            'wallet_balance' => (float) $org->wallet_balance,
                            'credits_added' => $creditsToAdd,
                            'stripe_event_id' => $event->id,
                        ]);
                    }
                }
            }

            return 'processed';
        });

        return response()->json(['status' => $result], 200);
    }
}
