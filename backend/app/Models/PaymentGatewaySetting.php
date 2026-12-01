<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

class PaymentGatewaySetting extends Model
{
    protected $fillable = [
        'provider',
        'publishable_key',
        'secret_key',
        'webhook_secret',
        'is_test_mode',
        'updated_by',
    ];

    protected $hidden = [
        'publishable_key',
        'secret_key',
        'webhook_secret',
    ];

    protected function casts(): array
    {
        return [
            'is_test_mode' => 'boolean',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function setEncryptedKeys(?string $publishableKey, ?string $secretKey, ?string $webhookSecret): void
    {
        if ($publishableKey !== null && $publishableKey !== '') {
            $this->publishable_key = Crypt::encryptString($publishableKey);
        }
        if ($secretKey !== null && $secretKey !== '') {
            $this->secret_key = Crypt::encryptString($secretKey);
        }
        if ($webhookSecret !== null && $webhookSecret !== '') {
            $this->webhook_secret = Crypt::encryptString($webhookSecret);
        }
    }

    public function getDecryptedSecretKey(): ?string
    {
        return $this->secret_key ? Crypt::decryptString($this->secret_key) : null;
    }

    public function getDecryptedPublishableKey(): ?string
    {
        return $this->publishable_key ? Crypt::decryptString($this->publishable_key) : null;
    }

    public function getDecryptedWebhookSecret(): ?string
    {
        return $this->webhook_secret ? Crypt::decryptString($this->webhook_secret) : null;
    }

    public static function mask(?string $plain): ?string
    {
        if (! $plain) {
            return null;
        }
        $len = strlen($plain);
        if ($len <= 8) {
            return str_repeat('•', $len);
        }
        $prefix = substr($plain, 0, min(8, $len - 4));
        $suffix = substr($plain, -4);

        return $prefix . '••••' . $suffix;
    }

    public function toMaskedArray(): array
    {
        return [
            'id' => $this->id,
            'provider' => $this->provider,
            'publishable_key_masked' => self::mask($this->getDecryptedPublishableKey()),
            'secret_key_masked' => self::mask($this->getDecryptedSecretKey()),
            'webhook_secret_masked' => self::mask($this->getDecryptedWebhookSecret()),
            'has_publishable_key' => (bool) $this->publishable_key,
            'has_secret_key' => (bool) $this->secret_key,
            'has_webhook_secret' => (bool) $this->webhook_secret,
            'is_test_mode' => $this->is_test_mode,
            'updated_at' => $this->updated_at,
        ];
    }
}
