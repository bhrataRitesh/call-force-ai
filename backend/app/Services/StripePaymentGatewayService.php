<?php

namespace App\Services;

use App\Contracts\Services\PaymentGatewayInterface;
use App\Events\DomainAuditEvent;
use App\Models\CreditPackage;
use App\Models\Organization;
use App\Models\PackagePurchase;
use App\Models\PaymentGatewaySetting;
use App\Models\ProcessedWebhookEvent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Stripe\StripeClient;
use Stripe\Webhook;

class StripePaymentGatewayService implements PaymentGatewayInterface
{
    public function createCheckoutSession(
        Organization $organization,
        CreditPackage $package,
        PackagePurchase $purchase
    ): array {
        $setting = PaymentGatewaySetting::where('provider', 'stripe')->first();
        $secretKey = $setting?->getDecryptedSecretKey();

        if (! $secretKey) {
            throw new \DomainException('Stripe secret key is not configured. Please configure Stripe Test Mode keys in Payment Settings.');
        }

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
                'organization_id' => (string) $organization->id,
                'package_id' => (string) $package->id,
                'purchase_id' => (string) $purchase->id,
            ],
            'success_url' => "{$frontendUrl}/organizations/{$organization->id}?checkout=success&session_id={CHECKOUT_SESSION_ID}",
            'cancel_url' => "{$frontendUrl}/organizations/{$organization->id}?checkout=cancelled",
        ]);

        $purchase->update(['stripe_session_id' => $session->id]);

        DomainAuditEvent::dispatch('payment.checkout_initiated', $purchase, null, [
            'organization_id' => $organization->id,
            'package_id' => $package->id,
            'stripe_session_id' => $session->id,
        ]);

        return [
            'checkout_url' => $session->url,
            'session_id' => $session->id,
            'purchase_id' => $purchase->id,
        ];
    }

    public function handleWebhook(string $payload, string $signatureHeader): string
    {
        $setting = PaymentGatewaySetting::where('provider', 'stripe')->first();
        $webhookSecret = $setting?->getDecryptedWebhookSecret() ?? config('services.stripe.webhook_secret');

        if (! $webhookSecret) {
            throw new \InvalidArgumentException('Webhook secret not configured.');
        }

        $event = Webhook::constructEvent($payload, $signatureHeader, $webhookSecret);

        return DB::transaction(function () use ($event, $payload) {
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
                $this->creditWalletForCompletedSession($event);
            }

            return 'processed';
        });
    }

    private function creditWalletForCompletedSession(object $event): void
    {
        $session = $event->data->object;
        $metadata = $session->metadata ?? null;
        $orgId = (int) ($metadata->organization_id ?? 0);
        $purchaseId = (int) ($metadata->purchase_id ?? 0);

        if ($orgId <= 0) {
            return;
        }

        $org = Organization::whereKey($orgId)->lockForUpdate()->first();
        if (! $org) {
            return;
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
                PackagePurchase::create([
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

            DomainAuditEvent::dispatch('wallet.credited_stripe', $org, [
                'wallet_balance' => $oldBalance,
            ], [
                'wallet_balance' => (float) $org->wallet_balance,
                'credits_added' => $creditsToAdd,
                'stripe_event_id' => $event->id,
            ]);
        }
    }
}
