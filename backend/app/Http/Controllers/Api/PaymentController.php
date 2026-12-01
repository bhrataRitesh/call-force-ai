<?php

namespace App\Http\Controllers\Api;

use App\Contracts\Services\PaymentGatewayInterface;
use App\Events\DomainAuditEvent;
use App\Http\Controllers\Controller;
use App\Models\CreditPackage;
use App\Models\Organization;
use App\Models\PackagePurchase;
use App\Models\PaymentGatewaySetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Stripe\Exception\SignatureVerificationException;
use UnexpectedValueException;

class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentGatewayInterface $paymentGateway
    ) {
    }

    public function getSettings(): JsonResponse
    {
        $setting = PaymentGatewaySetting::where('provider', 'razorpay')->first();

        return response()->json([
            'settings' => $setting ? $setting->toMaskedArray() : [
                'provider' => 'razorpay',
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

        $setting = PaymentGatewaySetting::firstOrNew(['provider' => 'razorpay']);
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

        DomainAuditEvent::dispatch('payment_gateway.updated', $setting, null, [
            'provider' => 'razorpay',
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

        $purchase = PackagePurchase::create([
            'organization_id' => $org->id,
            'credit_package_id' => $package->id,
            'amount_cents' => $package->price_cents,
            'credits_added' => $package->credits_given,
            'status' => 'pending',
        ]);

        try {
            return response()->json(
                $this->paymentGateway->createCheckoutSession($org, $package, $purchase)
            );
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function handleWebhook(Request $request): JsonResponse
    {
        $payload = $request->getContent();
        $sigHeader = (string) ($request->header('X-Razorpay-Signature') ?: $request->header('Stripe-Signature', ''));

        try {
            $status = $this->paymentGateway->handleWebhook($payload, $sigHeader);

            return response()->json(['status' => $status], 200);
        } catch (UnexpectedValueException|SignatureVerificationException|\InvalidArgumentException $e) {
            return response()->json(['message' => 'Invalid webhook signature.'], 400);
        }
    }
}
