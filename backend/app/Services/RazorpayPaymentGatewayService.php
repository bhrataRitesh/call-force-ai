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
use Illuminate\Support\Facades\Http;

class RazorpayPaymentGatewayService implements PaymentGatewayInterface
{
    public function createCheckoutSession(
        Organization $organization,
        CreditPackage $package,
        PackagePurchase $purchase
    ): array {
        $setting = PaymentGatewaySetting::where('provider', 'razorpay')->first();
        $keyId = $setting?->getDecryptedPublishableKey();
        $keySecret = $setting?->getDecryptedSecretKey();

        if (! $keyId || ! $keySecret) {
            throw new \DomainException('Razorpay Key ID and Key Secret are not configured. Please configure Razorpay Test Mode keys in Payment Settings.');
        }

        $frontendUrl = rtrim((string) config('callforce.frontend_url'), '/');

        $response = Http::withBasicAuth($keyId, $keySecret)
            ->post('https://api.razorpay.com/v1/payment_links', [
                'amount' => $package->price_cents,
                'currency' => 'INR',
                'description' => "{$package->name} ({$package->credits_given} Credits)",
                'customer' => [
                    'name' => $organization->name,
                    'email' => $organization->email,
                ],
                'notify' => [
                    'sms' => false,
                    'email' => false,
                ],
                'notes' => [
                    'organization_id' => (string) $organization->id,
                    'package_id' => (string) $package->id,
                    'purchase_id' => (string) $purchase->id,
                ],
                'callback_url' => "{$frontendUrl}/organizations/{$organization->id}?checkout=success",
                'callback_method' => 'get',
            ]);

        if ($response->failed()) {
            $errMsg = $response->json('error.description') ?? 'Failed to create Razorpay payment link.';
            throw new \DomainException("Razorpay API error: {$errMsg}");
        }

        $link = $response->json();
        $purchase->update(['stripe_session_id' => $link['id']]);

        DomainAuditEvent::dispatch('payment.checkout_initiated', $purchase, null, [
            'provider' => 'razorpay',
            'organization_id' => $organization->id,
            'package_id' => $package->id,
            'payment_link_id' => $link['id'],
        ]);

        return [
            'checkout_url' => $link['short_url'],
            'session_id' => $link['id'],
            'purchase_id' => $purchase->id,
        ];
    }

    public function handleWebhook(string $payload, string $signatureHeader): string
    {
        $setting = PaymentGatewaySetting::where('provider', 'razorpay')->first();
        $webhookSecret = $setting?->getDecryptedWebhookSecret() ?? config('services.razorpay.webhook_secret');

        if (! $webhookSecret) {
            throw new \InvalidArgumentException('Razorpay webhook secret not configured.');
        }

        $expectedSignature = hash_hmac('sha256', $payload, $webhookSecret);
        if (! $signatureHeader || ! hash_equals($expectedSignature, $signatureHeader)) {
            throw new \InvalidArgumentException('Invalid Razorpay webhook signature.');
        }

        $data = json_decode($payload, true);
        if (! is_array($data)) {
            throw new \InvalidArgumentException('Invalid JSON payload.');
        }

        $eventType = (string) ($data['event'] ?? 'unknown');
        $eventId = (string) (request()->header('X-Razorpay-Event-Id')
            ?: ($data['event_id'] ?? hash('sha256', $payload)));

        return DB::transaction(function () use ($eventId, $eventType, $payload, $data) {
            if (ProcessedWebhookEvent::where('stripe_event_id', $eventId)->exists()) {
                return 'already_processed';
            }

            try {
                ProcessedWebhookEvent::create([
                    'stripe_event_id' => $eventId,
                    'event_type' => $eventType,
                    'payload_hash' => hash('sha256', $payload),
                    'processed_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                return 'already_processed';
            }

            if (in_array($eventType, ['payment_link.paid', 'payment.captured', 'order.paid'], true)) {
                $this->creditWalletForPaidEvent($data, $eventId);
            }

            return 'processed';
        });
    }

    private function creditWalletForPaidEvent(array $data, string $eventId): void
    {
        $paymentLinkEntity = $data['payload']['payment_link']['entity'] ?? [];
        $paymentEntity = $data['payload']['payment']['entity'] ?? [];
        $orderEntity = $data['payload']['order']['entity'] ?? [];

        $notes = $paymentLinkEntity['notes']
            ?? $paymentEntity['notes']
            ?? $orderEntity['notes']
            ?? [];

        $orgId = (int) ($notes['organization_id'] ?? 0);
        $purchaseId = (int) ($notes['purchase_id'] ?? 0);
        $linkId = $paymentLinkEntity['id'] ?? null;
        $paymentId = $paymentEntity['id'] ?? null;

        if ($orgId <= 0) {
            return;
        }

        $org = Organization::whereKey($orgId)->lockForUpdate()->first();
        if (! $org) {
            return;
        }

        $purchase = $purchaseId > 0
            ? PackagePurchase::whereKey($purchaseId)->lockForUpdate()->first()
            : ($linkId ? PackagePurchase::where('stripe_session_id', $linkId)->lockForUpdate()->first() : null);

        $creditsToAdd = 0.0;
        if ($purchase && $purchase->status !== 'completed') {
            $creditsToAdd = (float) $purchase->credits_added;
            $purchase->update([
                'status' => 'completed',
                'stripe_payment_intent_id' => $paymentId,
                'completed_at' => now(),
            ]);
        } elseif (! $purchase && isset($notes['package_id'])) {
            $pkg = CreditPackage::find((int) $notes['package_id']);
            if ($pkg) {
                $creditsToAdd = (float) $pkg->credits_given;
                PackagePurchase::create([
                    'organization_id' => $org->id,
                    'credit_package_id' => $pkg->id,
                    'amount_cents' => $pkg->price_cents,
                    'credits_added' => $pkg->credits_given,
                    'stripe_session_id' => $linkId,
                    'stripe_payment_intent_id' => $paymentId,
                    'status' => 'completed',
                    'completed_at' => now(),
                ]);
            }
        }

        if ($creditsToAdd > 0) {
            $oldBalance = (float) $org->wallet_balance;
            $org->wallet_balance = round($oldBalance + $creditsToAdd, 4);
            $org->save();

            DomainAuditEvent::dispatch('wallet.credited_razorpay', $org, [
                'wallet_balance' => $oldBalance,
            ], [
                'wallet_balance' => (float) $org->wallet_balance,
                'credits_added' => $creditsToAdd,
                'razorpay_event_id' => $eventId,
            ]);
        }
    }
}
