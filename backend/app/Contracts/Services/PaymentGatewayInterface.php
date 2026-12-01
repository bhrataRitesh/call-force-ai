<?php

namespace App\Contracts\Services;

use App\Models\CreditPackage;
use App\Models\Organization;
use App\Models\PackagePurchase;

interface PaymentGatewayInterface
{
    public function createCheckoutSession(
        Organization $organization,
        CreditPackage $package,
        PackagePurchase $purchase
    ): array;

    public function handleWebhook(string $payload, string $signatureHeader): string;
}
